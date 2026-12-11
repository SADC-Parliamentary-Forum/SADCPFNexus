<?php

namespace App\Modules\Language\Services;

use App\Models\AuditLog;
use App\Models\Language\TermRelease;
use App\Models\Language\TermVariant;
use App\Models\User;
use App\Modules\Language\Support\LanguageAuthority;
use App\Modules\Language\Support\LanguageRegisterLock;
use App\Modules\Language\Support\LanguageRuleViolation;
use App\Modules\Language\Support\TermText;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Immutable terminology releases (Translation PRD §10–§11, MTR-06, MTR-09,
 * IMP-05, IMP-06). A release snapshots every approved value, per language,
 * with a manifest hash. Rollback publishes a new release carrying an earlier
 * release's content and records compensating status changes in the working
 * register, so the next ordinary release does not silently re-publish the
 * rolled-back values. No release is ever edited or deleted.
 */
class TermReleaseService
{
    private const EXPORT_COLUMNS = [
        'release_number', 'release_label', 'published_at', 'external_id', 'domain', 'language',
        'language_status', 'variant_type', 'form', 'revision', 'effective_date', 'usage_note', 'evidence',
    ];

    private const MANIFEST_FIELDS = [
        'variant_id', 'concept_id', 'external_id', 'domain', 'language', 'variant_type', 'form',
        'usage_note', 'evidence', 'revision', 'effective_date',
    ];

    public function __construct(private readonly LanguageAuthority $authority) {}

    public function publish(User $user, string $label, ?string $notes, ?int $rollbackToReleaseId): TermRelease
    {
        $this->authority->authorizeAuthority($user, 'language.term.publish_release');

        return DB::transaction(function () use ($user, $label, $notes, $rollbackToReleaseId): TermRelease {
            $tenantId = (int) $user->tenant_id;
            // Serialises release numbering and the snapshot against imports and decisions.
            LanguageRegisterLock::acquire($tenantId);

            $target = null;
            if ($rollbackToReleaseId !== null) {
                $target = TermRelease::where('tenant_id', $tenantId)->findOrFail($rollbackToReleaseId);
                $entries = $target->entries()->orderBy('id')->get()
                    ->map(fn ($e) => collect($e->getAttributes())->except(['id', 'release_id'])->all())->all();
                $compensation = $this->compensate($tenantId, array_column($entries, 'variant_id'), $user);
            } else {
                $entries = $this->approvedEntries($tenantId);
                if ($entries === []) {
                    throw new LanguageRuleViolation('nothing_approved', 'There are no approved values to publish yet.');
                }
            }

            // The hash covers every snapshotted field, not just the forms.
            $manifest = array_map(fn (array $e) => array_map('strval', array_intersect_key($e, array_flip(self::MANIFEST_FIELDS))), $entries);

            $release = TermRelease::create([
                'tenant_id' => $tenantId,
                'release_number' => (int) TermRelease::where('tenant_id', $tenantId)->max('release_number') + 1,
                'label' => $label,
                'notes' => $notes,
                'manifest_hash' => hash('sha256', json_encode($manifest, JSON_UNESCAPED_UNICODE)),
                'entry_count' => count($entries),
                'rollback_of_release_id' => $target?->id,
                'published_by' => $user->id,
                'published_at' => now(),
            ]);
            foreach (array_chunk($entries, 500) as $chunk) {
                $release->entries()->createMany($chunk);
            }

            AuditLog::record($target ? 'language.release.rolled_back' : 'language.release.published', [
                'auditable_type' => TermRelease::class, 'auditable_id' => $release->id,
                'new_values' => array_filter([
                    'release_number' => $release->release_number, 'manifest_hash' => $release->manifest_hash,
                    'entry_count' => $release->entry_count, 'rollback_of_release_id' => $target?->id,
                    'compensation' => $compensation ?? null,
                ], fn ($v) => $v !== null),
                'tags' => ['language', 'release'],
            ]);

            return $release;
        });
    }

    /** Evidence references are restricted (MTR-03): only working-register viewers receive them. */
    public function export(TermRelease $release, string $format, bool $includeEvidence): StreamedResponse
    {
        $rows = $release->entries()->orderBy('external_id')->orderBy('language')->orderBy('id')->get()
            ->map(fn ($e) => [
                $release->release_number, $release->label, $release->published_at->toIso8601String(),
                $e->external_id, $e->domain, $e->language, 'approved', $e->variant_type, $e->form,
                $e->revision, $e->effective_date?->toDateString(), $e->usage_note, $includeEvidence ? $e->evidence : '',
            ]);

        AuditLog::record('language.release.exported', [
            'auditable_type' => TermRelease::class, 'auditable_id' => $release->id,
            'new_values' => ['format' => $format, 'rows' => $rows->count(), 'evidence_included' => $includeEvidence],
            'tags' => ['language', 'release', 'export'],
        ]);
        $name = "terminology-release-{$release->release_number}";

        if ($format === 'xlsx') {
            return response()->streamDownload(function () use ($rows): void {
                $book = new Spreadsheet;
                $sheet = $book->getActiveSheet()->setTitle('Approved Terms');
                foreach ([self::EXPORT_COLUMNS, ...$rows->all()] as $r => $values) {
                    foreach (array_values($values) as $c => $value) {
                        // Typed as text, so nothing is ever evaluated as a formula.
                        $sheet->setCellExplicit([$c + 1, $r + 1], (string) $value, DataType::TYPE_STRING);
                    }
                }
                (new Xlsx($book))->save('php://output');
            }, "{$name}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::EXPORT_COLUMNS, escape: '');
            foreach ($rows as $values) {
                fputcsv($out, array_map([TermText::class, 'csvCell'], $values), escape: '');
            }
            fclose($out);
        }, "{$name}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return list<array<string, mixed>> */
    private function approvedEntries(int $tenantId): array
    {
        return TermVariant::query()
            ->join('language_term_concepts as c', 'c.id', '=', 'language_term_variants.concept_id')
            ->join('language_term_domains as d', 'd.id', '=', 'c.domain_id')
            ->where('language_term_variants.tenant_id', $tenantId)
            ->where('language_term_variants.status', TermVariant::STATUS_APPROVED)
            ->orderBy('c.external_id')->orderBy('language_term_variants.language')->orderBy('language_term_variants.id')
            ->get([
                'language_term_variants.id as variant_id', 'c.id as concept_id', 'c.external_id', 'd.name as domain',
                'language_term_variants.language', 'language_term_variants.variant_type', 'language_term_variants.form',
                'language_term_variants.normalized_form', 'c.usage_note', 'language_term_variants.evidence',
                'language_term_variants.revision', 'language_term_variants.effective_date',
            ])
            ->map(fn ($row) => [
                'tenant_id' => $tenantId, 'variant_id' => $row->variant_id, 'concept_id' => $row->concept_id, 'external_id' => $row->external_id,
                'domain' => $row->domain, 'language' => $row->language, 'variant_type' => $row->variant_type,
                'form' => $row->form, 'normalized_form' => $row->normalized_form, 'usage_note' => $row->usage_note,
                'evidence' => $row->evidence, 'revision' => $row->revision,
                'effective_date' => $row->getRawOriginal('effective_date'),
            ])
            ->all();
    }

    /**
     * Make the working register match a rollback target: approved values not
     * in the target are withdrawn; target values no longer approved are
     * restored. Each change is audited.
     *
     * @param  list<int>  $targetVariantIds
     * @return array{withdrawn: list<int>, restored: list<int>}
     */
    private function compensate(int $tenantId, array $targetVariantIds, User $user): array
    {
        $changes = ['withdrawn' => [], 'restored' => []];

        $toWithdraw = TermVariant::where('tenant_id', $tenantId)->where('status', TermVariant::STATUS_APPROVED)
            ->whereNotIn('id', $targetVariantIds)->lockForUpdate()->get();
        $toRestore = TermVariant::where('tenant_id', $tenantId)->whereIn('id', $targetVariantIds)
            ->where('status', '!=', TermVariant::STATUS_APPROVED)->lockForUpdate()->get();

        foreach ([[$toWithdraw, TermVariant::STATUS_WITHDRAWN, 'withdrawn'], [$toRestore, TermVariant::STATUS_APPROVED, 'restored']] as [$variants, $status, $key]) {
            foreach ($variants as $variant) {
                $previous = $variant->status;
                $variant->update(['status' => $status]);
                $changes[$key][] = $variant->id;
                AuditLog::record("language.variant.{$key}_by_rollback", [
                    'auditable_type' => TermVariant::class, 'auditable_id' => $variant->id,
                    'old_values' => ['status' => $previous],
                    'new_values' => ['status' => $status, 'actor_id' => $user->id],
                    'tags' => ['language', 'release'],
                ]);
            }
        }

        return $changes;
    }
}
