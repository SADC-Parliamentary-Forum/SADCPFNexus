<?php

namespace App\Modules\Language\Services;

use App\Models\AuditLog;
use App\Models\Language\TermConcept;
use App\Models\Language\TermDomain;
use App\Models\Language\TermImport;
use App\Models\Language\TermVariant;
use App\Models\User;
use App\Modules\Language\Import\MasterTermsReader;
use App\Modules\Language\Support\LanguageRegisterLock;
use App\Modules\Language\Support\LanguageRuleViolation;
use App\Modules\Language\Support\RehearsalRolledBack;
use App\Modules\Language\Support\TermText;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Master Terms import (Translation PRD §11, IMP-01..IMP-04).
 *
 * preview() classifies every row as new / unchanged / changed / conflicting /
 * invalid and stores that plan without touching the register. commit()
 * re-plans against the live register under a lock and refuses if the plan
 * moved since preview, so a commit applies exactly what was previewed. An
 * import never approves or publishes anything: every imported value is a
 * draft authored by the committing user, and approval claims in the file are
 * kept only as history.
 */
class TermImportService
{
    /** Master Terms file columns carry these three languages. */
    private const FILE_LANGUAGES = ['en', 'fr', 'pt'];

    private const KNOWN_STATUSES = ['draft', 'submitted', 'in review', 'approved', 'rejected', 'deprecated', 'published'];

    private const CLAIMED_APPROVALS = ['approved', 'published'];

    /** @var array<string, int> next revision per "concept_id:language" during a commit */
    private array $revisions = [];

    public function __construct(
        private readonly MasterTermsReader $reader,
        private readonly LanguageSettingsService $settings,
    ) {}

    public function preview(User $user, UploadedFile $file): TermImport
    {
        $parsed = $this->reader->read($file);
        $plan = $this->plan((int) $user->tenant_id, $parsed['rows']);

        $import = TermImport::create([
            'tenant_id' => $user->tenant_id,
            'original_filename' => mb_substr($file->getClientOriginalName(), 0, 255),
            'file_type' => $parsed['file_type'],
            'input_hash' => $parsed['hash'],
            'status' => 'previewed',
            'rows' => $plan['rows'],
            'summary' => $plan['summary'],
            'unknown_domains' => $plan['unknown_domains'],
            'plan_hash' => $plan['plan_hash'],
            'created_by' => $user->id,
        ]);

        AuditLog::record('language.import.previewed', [
            'auditable_type' => TermImport::class, 'auditable_id' => $import->id,
            'new_values' => ['input_hash' => $import->input_hash, 'summary' => $import->summary],
            'tags' => ['language', 'import'],
        ]);

        return $import;
    }

    public function commit(User $user, TermImport $import, bool $createUnknownDomains): TermImport
    {
        return DB::transaction(function () use ($user, $import, $createUnknownDomains): TermImport {
            LanguageRegisterLock::acquire((int) $import->tenant_id);
            $import = TermImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($import->status === 'committed') {
                return $import;
            }

            $tenantId = (int) $import->tenant_id;
            $plan = $this->plan($tenantId, array_map(fn (array $r) => $r['values'], $import->rows));
            if (! hash_equals($import->plan_hash, $plan['plan_hash'])) {
                throw new LanguageRuleViolation('register_changed',
                    'The register changed after this preview. Run the preview again.', 409);
            }
            if ($plan['unknown_domains'] !== [] && ! $createUnknownDomains) {
                throw new LanguageRuleViolation('unknown_domains',
                    'Some domains do not exist yet. Confirm them to create them.', 422,
                    ['unknown_domains' => $plan['unknown_domains']]);
            }

            if ($this->settings->setting($tenantId, 'require_import_rehearsal') && ! $this->rehearsedCleanly($import)) {
                throw new LanguageRuleViolation('rehearsal_required',
                    'Run a rehearsal of this import and resolve any failure before committing.', 409);
            }

            $result = $this->apply($user, $import, $plan);

            $import->update([
                'status' => 'committed',
                'result' => $result,
                'committed_by' => $user->id,
                'committed_at' => now(),
            ]);

            AuditLog::record('language.import.committed', [
                'auditable_type' => TermImport::class, 'auditable_id' => $import->id,
                'new_values' => ['input_hash' => $import->input_hash, 'result' => $result],
                'tags' => ['language', 'import'],
            ]);

            return $import;
        });
    }

    /**
     * Run the full commit against the live register inside a transaction that
     * is always rolled back — the stand-in for a staging rehearsal. It proves
     * the write path (constraints, revisions, domains) without leaving data,
     * and records the outcome on the import. Nothing it writes, including the
     * audit rows of the simulated commit, survives.
     */
    public function rehearse(User $user, TermImport $import, bool $createUnknownDomains): TermImport
    {
        return DB::transaction(function () use ($user, $import, $createUnknownDomains): TermImport {
            LanguageRegisterLock::acquire((int) $import->tenant_id);
            $import = TermImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($import->status === 'committed') {
                throw new LanguageRuleViolation('already_committed', 'This import is already committed.', 409);
            }

            $plan = $this->plan((int) $import->tenant_id, array_map(fn (array $r) => $r['values'], $import->rows));
            if (! hash_equals($import->plan_hash, $plan['plan_hash'])) {
                throw new LanguageRuleViolation('register_changed',
                    'The register changed after this preview. Run the preview again.', 409);
            }
            if ($plan['unknown_domains'] !== [] && ! $createUnknownDomains) {
                throw new LanguageRuleViolation('unknown_domains',
                    'Some domains do not exist yet. Confirm them to create them.', 422,
                    ['unknown_domains' => $plan['unknown_domains']]);
            }

            $result = null;
            $failure = null;
            try {
                DB::transaction(function () use ($user, $import, $plan, &$result): void {
                    $result = $this->apply($user, $import, $plan);
                    throw new RehearsalRolledBack;
                });
            } catch (RehearsalRolledBack) {
                // Expected: the savepoint is rolled back and the register is untouched.
            } catch (QueryException $e) {
                // Report the database's refusal without leaking SQL or bound values.
                $failure = ['code' => 'database_error', 'sqlstate' => (string) ($e->errorInfo[0] ?? $e->getCode())];
            }

            $outcome = ['ok' => $failure === null, 'result' => $failure === null ? $result : null, 'failure' => $failure];
            $import->update([
                'rehearsed_plan_hash' => $plan['plan_hash'],
                'rehearsal_result' => $outcome,
                'rehearsed_by' => $user->id,
                'rehearsed_at' => now(),
            ]);

            AuditLog::record('language.import.rehearsed', [
                'auditable_type' => TermImport::class, 'auditable_id' => $import->id,
                'new_values' => ['input_hash' => $import->input_hash, 'outcome' => $outcome],
                'tags' => ['language', 'import'],
            ]);

            return $import;
        });
    }

    private function rehearsedCleanly(TermImport $import): bool
    {
        return ($import->rehearsal_result['ok'] ?? false) === true
            && $import->rehearsed_plan_hash !== null
            && hash_equals($import->rehearsed_plan_hash, $import->plan_hash);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>, unknown_domains: list<string>, plan_hash: string}
     */
    private function plan(int $tenantId, array $rows): array
    {
        $ids = array_values(array_filter(array_column($rows, 'term_id'), fn ($v) => $v !== ''));
        $idCounts = array_count_values($ids);
        $concepts = $this->conceptsByExternalId($tenantId, $ids);
        $domains = TermDomain::where('tenant_id', $tenantId)->pluck('id', 'normalized_name');

        $planned = [];
        $unknownDomains = [];
        foreach ($rows as $values) {
            $issues = $this->validate($values, $idCounts);
            $concept = $concepts->get($values['term_id']);
            $actions = [];

            if (! $this->hasError($issues) && $concept !== null) {
                [$actions, $warnings] = $this->compare($concept, $values);
                $issues = [...$issues, ...$warnings];
                $touches = array_diff($actions, ['unchanged', 'absent']) !== [];
                if ($touches && (int) $values['revision'] < $concept->source_revision) {
                    $issues[] = $this->issue('error', 'revision', 'stale_revision',
                        "Revision {$values['revision']} is older than the register's revision {$concept->source_revision}.");
                }
            } elseif (! $this->hasError($issues)) {
                foreach (self::FILE_LANGUAGES as $lang) {
                    $actions[$lang] = $values[$lang] === '' ? 'absent' : 'new';
                }
            }

            $classification = match (true) {
                $this->hasError($issues) => 'invalid',
                $concept === null => 'new',
                in_array('conflict', $actions, true) => 'conflicting',
                array_intersect($actions, ['new', 'revise', 'evidence', 'update']) !== [] => 'changed',
                default => 'unchanged',
            };

            if ($classification !== 'invalid') {
                $fold = TermText::fold($values['domain']);
                if (! $domains->has($fold)) {
                    $unknownDomains[$fold] ??= $values['domain'];
                    $issues[] = $this->issue('warning', 'domain', 'unknown_domain', "Domain \"{$values['domain']}\" is not in the register yet.");
                }
            }

            $planned[] = [
                'row' => $values['row'],
                'term_id' => $values['term_id'],
                'classification' => $classification,
                'actions' => $classification === 'invalid' ? [] : $actions,
                'issues' => $issues,
                'values' => $values,
            ];
        }

        $summary = ['total' => count($planned)];
        foreach (['new', 'unchanged', 'changed', 'conflicting', 'invalid'] as $class) {
            $summary[$class] = count(array_filter($planned, fn ($r) => $r['classification'] === $class));
        }
        $summary['warnings'] = array_sum(array_map(
            fn ($r) => count(array_filter($r['issues'], fn ($i) => $i['severity'] === 'warning')), $planned));

        $fingerprint = array_map(fn ($r) => [$r['row'], $r['term_id'], $r['classification'], $r['actions']], $planned);

        return [
            'rows' => $planned,
            'summary' => $summary,
            'unknown_domains' => array_values($unknownDomains),
            'plan_hash' => hash('sha256', json_encode([$fingerprint, array_keys($unknownDomains)])),
        ];
    }

    /** @return list<array<string, string>> */
    private function validate(array $values, array $idCounts): array
    {
        $issues = [];
        $id = $values['term_id'];

        if ($id === '') {
            $issues[] = $this->issue('error', 'term_id', 'missing_term_id', 'term_id is required.');
        } elseif (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $id)) {
            $issues[] = $this->issue('error', 'term_id', 'invalid_term_id', 'term_id may only contain letters, digits, dot, dash and underscore.');
        } elseif (($idCounts[$id] ?? 0) > 1) {
            $issues[] = $this->issue('error', 'term_id', 'duplicate_term_id', "term_id {$id} appears more than once in the file.");
        }

        if ($values['domain'] === '') {
            $issues[] = $this->issue('error', 'domain', 'missing_domain', 'domain is required.');
        } elseif (mb_strlen($values['domain']) > 120) {
            $issues[] = $this->issue('error', 'domain', 'value_too_long', 'domain is longer than 120 characters.');
        }

        if ($values['en'] === '') {
            $issues[] = $this->issue('error', 'en', 'missing_en', 'The English concept label is required.');
        }
        foreach (self::FILE_LANGUAGES as $lang) {
            if (mb_strlen($values[$lang]) > 500) {
                $issues[] = $this->issue('error', $lang, 'value_too_long', "{$lang} is longer than 500 characters.");
            }
        }
        foreach (['usage_note' => 5000, 'en_source_reference' => 500, 'fr_evidence' => 5000, 'pt_evidence' => 5000,
            'fr_approved_by' => 255, 'pt_approved_by' => 255] as $field => $max) {
            if (mb_strlen($values[$field]) > $max) {
                $issues[] = $this->issue('error', $field, 'value_too_long', "{$field} is longer than {$max} characters.");
            }
        }

        if (! ctype_digit($values['revision']) || (int) $values['revision'] < 1) {
            $issues[] = $this->issue('error', 'revision', 'invalid_revision', 'revision must be a positive whole number.');
        }

        foreach (['fr', 'pt'] as $lang) {
            $status = strtolower($values["{$lang}_status"]);
            if (in_array($status, self::CLAIMED_APPROVALS, true)) {
                $issues[] = $this->issue('warning', "{$lang}_status", 'claimed_approval_not_trusted',
                    'The file marks this value approved. It is imported as a draft and needs a language review.');
            } elseif ($status !== '' && ! in_array($status, self::KNOWN_STATUSES, true)) {
                $issues[] = $this->issue('warning', "{$lang}_status", 'unknown_status', "Status \"{$values["{$lang}_status"]}\" is not recognised; imported as a draft.");
            }
        }

        return $issues;
    }

    /**
     * Compare a file row with the register's current values for that concept.
     * Approved content is never changed by an import: differing values become
     * candidates and differing concept metadata is reported, not applied. A
     * value that was already decided (rejected, superseded, withdrawn) is not
     * re-staged, so re-importing the same file stays idempotent.
     *
     * @return array{0: array<string, string>, 1: list<array<string, string>>}
     */
    private function compare(TermConcept $concept, array $values): array
    {
        $warnings = [];
        $metaChanged = TermText::fold($concept->domain->name) !== TermText::fold($values['domain'])
            || (string) $concept->usage_note !== $values['usage_note']
            || (string) $concept->source_reference !== $values['en_source_reference'];
        $hasApproved = $concept->variants->contains('status', TermVariant::STATUS_APPROVED);

        $actions = ['meta' => match (true) {
            ! $metaChanged => 'unchanged',
            $hasApproved => 'conflict',
            default => 'update',
        }];
        if ($actions['meta'] === 'conflict') {
            $warnings[] = $this->issue('warning', 'usage_note', 'metadata_change_requires_review',
                'Domain, usage note or source reference differ from a concept that has approved values. The change is not applied.');
        }

        foreach (self::FILE_LANGUAGES as $lang) {
            $form = $values[$lang];
            if ($form === '') {
                $actions[$lang] = 'absent';

                continue;
            }
            [$approved, $pending, $decidedForms] = $this->currentValues($concept, $lang);
            $evidence = $lang === 'en' ? '' : $values["{$lang}_evidence"];

            $actions[$lang] = match (true) {
                $approved?->form === $form => 'unchanged',
                $pending?->form === $form => $pending->status === TermVariant::STATUS_DRAFT
                    && $evidence !== '' && $evidence !== (string) $pending->evidence ? 'evidence' : 'unchanged',
                in_array($form, $decidedForms, true) => 'decided',
                // Someone else's submitted proposal is never superseded by an import.
                $approved !== null, $pending?->status === TermVariant::STATUS_SUBMITTED => 'conflict',
                $pending !== null => 'revise',
                default => 'new',
            };
            if ($actions[$lang] === 'decided') {
                $actions[$lang] = 'unchanged';
                $warnings[] = $this->issue('warning', $lang, 'previously_decided',
                    "The {$lang} value was already reviewed and closed; it is not staged again.");
            }
        }

        return [$actions, $warnings];
    }

    /** @return array{0: ?TermVariant, 1: ?TermVariant, 2: list<string>} approved value, latest pending value, closed forms */
    private function currentValues(TermConcept $concept, string $lang): array
    {
        $values = $concept->variants->where('language', $lang)->where('variant_type', 'preferred');

        return [
            $values->firstWhere('status', TermVariant::STATUS_APPROVED),
            $values->whereIn('status', TermVariant::PENDING_STATUSES)->sortByDesc('revision')->first(),
            $values->whereIn('status', [TermVariant::STATUS_REJECTED, TermVariant::STATUS_SUPERSEDED, TermVariant::STATUS_WITHDRAWN])
                ->pluck('form')->all(),
        ];
    }

    private function apply(User $user, TermImport $import, array $plan): array
    {
        $tenantId = (int) $import->tenant_id;
        $result = ['concepts_created' => 0, 'concepts_updated' => 0, 'variants_created' => 0,
            'variants_superseded' => 0, 'candidates_created' => 0, 'evidence_updated' => 0,
            'rows_unchanged' => 0, 'rows_skipped_invalid' => 0, 'domains_created' => 0];

        $domains = TermDomain::where('tenant_id', $tenantId)->pluck('id', 'normalized_name');
        foreach ($plan['unknown_domains'] as $name) {
            $domain = TermDomain::create([
                'tenant_id' => $tenantId, 'name' => $name, 'normalized_name' => TermText::fold($name),
                'created_by' => $user->id,
            ]);
            $domains->put($domain->normalized_name, $domain->id);
            $result['domains_created']++;
            AuditLog::record('language.domain.created', [
                'auditable_type' => TermDomain::class, 'auditable_id' => $domain->id,
                'new_values' => ['name' => $name, 'import_id' => $import->id], 'tags' => ['language', 'import'],
            ]);
        }

        $concepts = $this->conceptsByExternalId($tenantId, array_column($plan['rows'], 'term_id'));
        // One query for the current revision of every touched slot (no per-row max()).
        $this->revisions = TermVariant::whereIn('concept_id', $concepts->pluck('id'))->where('variant_type', 'preferred')
            ->groupBy('concept_id', 'language')
            ->selectRaw('concept_id, language, MAX(revision) AS max_revision')->get()
            ->mapWithKeys(fn ($r) => ["{$r->concept_id}:{$r->language}" => (int) $r->max_revision])->all();

        foreach ($plan['rows'] as $row) {
            $values = $row['values'];
            $domainId = $domains->get(TermText::fold($values['domain']));

            if ($row['classification'] === 'invalid') {
                $result['rows_skipped_invalid']++;

                continue;
            }
            if ($row['classification'] === 'unchanged') {
                $result['rows_unchanged']++;

                continue;
            }

            $concept = $concepts->get($values['term_id']);
            if ($concept === null) {
                $concept = TermConcept::create([
                    'tenant_id' => $tenantId, 'external_id' => $values['term_id'], 'domain_id' => $domainId,
                    'usage_note' => $values['usage_note'] ?: null, 'source_reference' => $values['en_source_reference'] ?: null,
                    'source_revision' => (int) $values['revision'], 'created_by' => $user->id, 'import_id' => $import->id,
                ]);
                $concept->setRelation('variants', new Collection);
                $result['concepts_created']++;
            } else {
                $updates = ['source_revision' => max($concept->source_revision, (int) $values['revision'])];
                if (($row['actions']['meta'] ?? 'unchanged') === 'update') {
                    $updates += [
                        'domain_id' => $domainId,
                        'usage_note' => $values['usage_note'] ?: null,
                        'source_reference' => $values['en_source_reference'] ?: null,
                    ];
                }
                $concept->fill($updates);
                if ($concept->isDirty()) {
                    AuditLog::record('language.concept.updated', [
                        'auditable_type' => TermConcept::class, 'auditable_id' => $concept->id,
                        'old_values' => array_intersect_key($concept->getOriginal(), $concept->getDirty()),
                        'new_values' => $concept->getDirty(), 'tags' => ['language', 'import'],
                    ]);
                    $concept->save();
                    $result['concepts_updated']++;
                }
            }

            foreach (self::FILE_LANGUAGES as $lang) {
                $this->applyLanguage($user, $import, $concept, $lang, $row['actions'][$lang], $values, $result);
            }
        }

        return $result;
    }

    private function applyLanguage(User $user, TermImport $import, TermConcept $concept, string $lang, string $action, array $values, array &$result): void
    {
        if (in_array($action, ['absent', 'unchanged'], true)) {
            return;
        }
        [$approved, $pending] = $this->currentValues($concept, $lang);
        $evidence = $lang === 'en' ? null : ($values["{$lang}_evidence"] ?: null);

        if ($action === 'evidence') {
            $pending->update(['evidence' => $evidence]);
            $result['evidence_updated']++;

            return;
        }

        $attributes = [
            'tenant_id' => $concept->tenant_id, 'concept_id' => $concept->id, 'language' => $lang,
            'variant_type' => 'preferred', 'form' => $values[$lang], 'normalized_form' => TermText::fold($values[$lang]),
            'evidence' => $evidence, 'status' => TermVariant::STATUS_DRAFT,
            'revision' => $this->revisions["{$concept->id}:{$lang}"] = ($this->revisions["{$concept->id}:{$lang}"] ?? 0) + 1,
            'created_by' => $user->id, 'import_id' => $import->id,
            'legacy_status' => $lang === 'en' ? null : ($values["{$lang}_status"] ?: null),
            'legacy_approved_by' => $lang === 'en' ? null : ($values["{$lang}_approved_by"] ?: null),
        ];

        if ($action === 'revise') {
            $pending->update(['status' => TermVariant::STATUS_SUPERSEDED]);
            $attributes['supersedes_variant_id'] = $pending->id;
            $result['variants_superseded']++;
        }
        if ($action === 'conflict') {
            $attributes['conflicts_with_variant_id'] = ($approved ?? $pending)->id;
            $result['candidates_created']++;
        }

        $variant = TermVariant::create($attributes);
        $concept->variants->push($variant);
        $result['variants_created']++;
    }

    /** @param list<string> $externalIds */
    private function conceptsByExternalId(int $tenantId, array $externalIds): Collection
    {
        return TermConcept::where('tenant_id', $tenantId)
            ->whereIn('external_id', array_values(array_unique(array_filter($externalIds))))
            ->with(['domain', 'variants' => fn ($q) => $q->where('variant_type', 'preferred')])
            ->get()
            ->keyBy('external_id');
    }

    private function hasError(array $issues): bool
    {
        return in_array('error', array_column($issues, 'severity'), true);
    }

    /** @return array<string, string> */
    private function issue(string $severity, string $field, string $code, string $message): array
    {
        return compact('severity', 'field', 'code', 'message');
    }
}
