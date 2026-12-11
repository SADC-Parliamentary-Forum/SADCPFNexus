<?php

namespace Tests\Feature\Language;

use App\Models\Language\LanguageRoleAssignment;
use App\Models\Language\LanguageServicePolicy;
use App\Models\Language\TermVariant;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Language\Services\LanguageSettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

/**
 * Shared actors and seed-file helpers for the terminology tests. The roles a
 * real tenant uses are pending the PRD E0-02 policy workshop, so tests grant
 * the language.* permissions directly to staff users. Language authority
 * (review, release) additionally needs an in-force designation in the
 * named-reviewer register, which designate() writes directly.
 */
trait LanguageTestHelpers
{
    private const HEADER = ['term_id', 'domain', 'en', 'fr', 'pt', 'fr_status', 'pt_status', 'usage_note',
        'en_source_reference', 'fr_evidence', 'pt_evidence', 'fr_approved_by', 'pt_approved_by', 'revision'];

    private function userWith(array $permissions, ?Tenant $tenant = null): User
    {
        $user = $this->makeUser('staff', $tenant ?? $this->tenant);
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function coordinator(?Tenant $tenant = null): User
    {
        return $this->userWith([
            'language.term.view', 'language.term.view_working', 'language.term.manage',
            'language.term.import', 'language.term.propose', 'language.term.export',
        ], $tenant);
    }

    /** @param list<string> $languages */
    private function reviewer(array $languages, ?Tenant $tenant = null): User
    {
        $user = $this->userWith(['language.term.view', 'language.term.view_working'], $tenant);
        foreach ($languages as $language) {
            $this->designate($user, LanguageRoleAssignment::ROLE_REVIEWER, $language);
        }

        return $user;
    }

    private function releaseAuthority(?Tenant $tenant = null): User
    {
        $user = $this->userWith(['language.term.view', 'language.term.view_working', 'language.term.export'], $tenant);

        return $this->designate($user, LanguageRoleAssignment::ROLE_RELEASE_AUTHORITY);
    }

    /** An active, confirmed designation plus the permission confirmation grants (see LanguageSettingsService). */
    private function designate(User $user, string $role, ?string $language = null): User
    {
        $assignment = LanguageRoleAssignment::create([
            'tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'role' => $role, 'language' => $language,
            'starts_on' => today(), 'reason' => 'Designated for the test', 'status' => LanguageRoleAssignment::STATUS_ACTIVE,
            'assigned_by' => 0, 'decided_by' => 0, 'decided_at' => now(),
        ]);
        $user->givePermissionTo(LanguageSettingsService::permissionFor($assignment));

        return $user;
    }

    /** Approved policy for the tenant without the import-rehearsal gate, for tests that commit directly. */
    private function withoutRehearsalRule(?Tenant $tenant = null): void
    {
        LanguageServicePolicy::create([
            'tenant_id' => ($tenant ?? $this->tenant)->id, 'version' => 1, 'status' => LanguageServicePolicy::STATUS_APPROVED,
            'effective_from' => today(), 'created_by' => 0, 'approved_by' => 0, 'approved_at' => now(),
            'settings' => ['require_import_rehearsal' => false] + LanguageSettingsService::DEFAULTS,
        ]);
    }

    private function seedCsv(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'SADC_PF_Master_Terms_v0.1.csv',
            file_get_contents(base_path('tests/Fixtures/language/SADC_PF_Master_Terms_v0.1.csv')),
        );
    }

    private function seedXlsx(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'SADC_PF_Master_Translation_Register_v0.1.xlsx',
            file_get_contents(base_path('tests/Fixtures/language/SADC_PF_Master_Translation_Register_v0.1.xlsx')),
        );
    }

    /** @param list<list<string>> $rows */
    private function csvString(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, self::HEADER, escape: '');
        foreach ($rows as $row) {
            fputcsv($handle, $row, escape: '');
        }
        rewind($handle);

        return "\xEF\xBB\xBF".stream_get_contents($handle);
    }

    /** @param list<list<string>> $rows */
    private function csv(array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('terms.csv', $this->csvString($rows));
    }

    private function previewAndCommit(User $coordinator, UploadedFile $file): TestResponse
    {
        $preview = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $file], ['Accept' => 'application/json'])
            ->assertCreated();

        return $this->asUser($coordinator)
            ->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit", ['create_unknown_domains' => true]);
    }

    private function variant(string $externalId, string $language): TermVariant
    {
        return TermVariant::whereHas('concept', fn ($q) => $q->where('external_id', $externalId))
            ->where('language', $language)->whereIn('status', ['draft', 'submitted'])
            ->latest('id')->firstOrFail();
    }

    private function approve(string $externalId, string $language, User $reviewer): TermVariant
    {
        $variant = $this->variant($externalId, $language);

        $this->asUser($reviewer)->postJson("/api/v1/language/variants/{$variant->id}/decision", [
            'decision' => 'approve',
            'revision' => $variant->revision,
            'evidence' => 'SADC PF Constitution (FR), Art. 11, p.7',
            'reason' => 'Matches the official text.',
            'effective_date' => now()->toDateString(),
        ])->assertOk();

        return $variant->fresh();
    }
}
