<?php

namespace Tests\Feature\Language;

use App\Models\AuditLog;
use App\Models\Language\LanguageRoleAssignment;
use App\Models\Language\TermConcept;
use App\Models\Language\TermVariant;
use App\Models\ProcurementPolicyProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Language\Services\LanguageSettingsService;
use Tests\TestCase;

/**
 * Editable Translation Services settings (PRD §2, PRC-03, §15): versioned
 * policy, the named-reviewer register with a two-person rule, and import
 * rehearsal in place of a staging environment.
 */
class LanguageSettingsTest extends TestCase
{
    use LanguageTestHelpers;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
    }

    private function settingsManager(): User
    {
        return $this->userWith(['language.settings.view', 'language.settings.manage']);
    }

    private function policyPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'effective_from' => today()->toDateString(),
            'policy_reference' => 'Policy workshop minute 2026-12',
            'settings' => [
                'workshop_status' => 'ratified',
                'internal_capacity_word_limit' => 5000,
                'invoice_variance_tolerance_percent' => 2,
                'independent_qa_required' => true,
                'default_turnaround_working_days' => 7,
                'require_import_rehearsal' => false,
                'supplier_mfa_required' => true,
            ],
        ], $overrides);
    }

    private function draftPolicy(User $author, array $overrides = []): int
    {
        return $this->asUser($author)->postJson('/api/v1/language/settings/policies', $this->policyPayload($overrides))
            ->assertCreated()->json('data.id');
    }

    private function proposeDesignation(User $proposer, User $target, array $overrides = []): int
    {
        return $this->asUser($proposer)->postJson('/api/v1/language/settings/assignments', array_merge([
            'user_id' => $target->id, 'role' => 'reviewer', 'language' => 'fr',
            'starts_on' => today()->toDateString(), 'reason' => 'Named French reviewer per workshop',
        ], $overrides))->assertCreated()->json('data.id');
    }

    public function test_defaults_apply_until_a_policy_is_approved_and_viewing_needs_permission(): void
    {
        $this->asUser($this->userWith(['language.term.view']))->getJson('/api/v1/language/settings/policy')->assertForbidden();

        $this->asUser($this->userWith(['language.settings.view']))->getJson('/api/v1/language/settings/policy')
            ->assertOk()
            ->assertJsonPath('data.source', 'defaults')
            ->assertJsonPath('data.settings.require_import_rehearsal', true)
            ->assertJsonPath('data.settings.workshop_status', 'provisional');
    }

    public function test_policy_version_needs_a_second_person_and_is_immutable_once_approved(): void
    {
        $author = $this->settingsManager();
        $approver = $this->settingsManager();
        $profile = ProcurementPolicyProfile::create([
            'tenant_id' => $this->tenant->id, 'key' => 'translation', 'name' => 'Translation bands',
            'direct_purchase_limit' => 1000, 'quotation_limit' => 20000, 'tender_threshold' => 20000,
            'minimum_quotes_required' => 3, 'split_lookback_days' => 30, 'split_enforcement' => 'hard',
            'is_active' => true, 'is_default' => false,
        ]);

        $id = $this->draftPolicy($author, ['settings' => ['procurement_policy_profile_id' => $profile->id, 'not_a_setting' => 'x']]);

        $this->asUser($author)->postJson("/api/v1/language/settings/policies/{$id}/approve")
            ->assertForbidden()->assertJsonPath('code', 'four_eyes_required');
        $this->asUser($author)->getJson('/api/v1/language/settings/policy')->assertJsonPath('data.source', 'defaults');

        $this->asUser($approver)->postJson("/api/v1/language/settings/policies/{$id}/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $current = $this->asUser($author)->getJson('/api/v1/language/settings/policy')->assertOk();
        $current->assertJsonPath('data.source', 'policy')
            ->assertJsonPath('data.settings.default_turnaround_working_days', 7)
            ->assertJsonPath('data.procurement_profile.quotation_limit', fn ($v) => (float) $v === 20000.0);
        $this->assertArrayNotHasKey('not_a_setting', $current->json('data.settings'));

        $this->asUser($author)->putJson("/api/v1/language/settings/policies/{$id}", $this->policyPayload())
            ->assertStatus(409)->assertJsonPath('code', 'not_draft');
        $this->assertTrue(AuditLog::where('event', 'language.policy.approved')->where('auditable_id', $id)->exists());
    }

    public function test_policy_references_and_values_are_validated(): void
    {
        $author = $this->settingsManager();
        $foreignProfile = ProcurementPolicyProfile::create([
            'tenant_id' => Tenant::factory()->create()->id, 'key' => 'x', 'name' => 'Other tenant',
            'direct_purchase_limit' => 1, 'quotation_limit' => 2, 'tender_threshold' => 2, 'minimum_quotes_required' => 3,
            'split_lookback_days' => 30, 'split_enforcement' => 'hard', 'is_active' => true, 'is_default' => false,
        ]);

        $this->asUser($author)->postJson('/api/v1/language/settings/policies', $this->policyPayload([
            'settings' => ['procurement_policy_profile_id' => $foreignProfile->id, 'invoice_variance_tolerance_percent' => 90],
        ]))->assertStatus(422)->assertJsonValidationErrors([
            'settings.procurement_policy_profile_id', 'settings.invoice_variance_tolerance_percent',
        ]);
    }

    public function test_retroactive_policy_is_refused_and_future_policy_waits_for_its_date(): void
    {
        $author = $this->settingsManager();
        $approver = $this->settingsManager();

        $past = $this->draftPolicy($author, ['effective_from' => today()->subDay()->toDateString()]);
        $this->asUser($approver)->postJson("/api/v1/language/settings/policies/{$past}/approve")
            ->assertStatus(422)->assertJsonPath('code', 'retroactive_policy');

        $future = $this->draftPolicy($author, ['effective_from' => today()->addDays(10)->toDateString()]);
        $this->asUser($approver)->postJson("/api/v1/language/settings/policies/{$future}/approve")->assertOk();
        $this->asUser($author)->getJson('/api/v1/language/settings/policy')->assertJsonPath('data.source', 'defaults');

        $inTenDays = app(LanguageSettingsService::class)->current($this->tenant->id, today()->addDays(10));
        $this->assertSame($future, $inTenDays['policy']?->id);
    }

    public function test_designation_follows_the_two_person_rule_and_confers_authority_only_once_confirmed(): void
    {
        $this->withoutRehearsalRule();
        $this->previewAndCommit($this->coordinator(), $this->seedCsv())->assertOk();
        $proposer = $this->settingsManager();
        $confirmer = $this->settingsManager();
        $candidate = $this->userWith(['language.term.view', 'language.term.view_working']);
        $variant = $this->variant('MTR-0003', 'fr');
        $decision = fn () => $this->asUser($candidate->fresh())->postJson("/api/v1/language/variants/{$variant->id}/decision", [
            'decision' => 'approve', 'revision' => $variant->revision, 'evidence' => 'Constitution FR, Art. 11',
            'effective_date' => today()->toDateString(),
        ]);

        $this->asUser($proposer)->postJson('/api/v1/language/settings/assignments', [
            'user_id' => $proposer->id, 'role' => 'reviewer', 'language' => 'fr',
            'starts_on' => today()->toDateString(), 'reason' => 'Myself',
        ])->assertForbidden()->assertJsonPath('code', 'self_assignment');

        $id = $this->proposeDesignation($proposer, $candidate);
        $decision()->assertForbidden(); // pending confers nothing

        $this->asUser($proposer)->postJson("/api/v1/language/settings/assignments/{$id}/decision", ['decision' => 'confirm'])
            ->assertForbidden()->assertJsonPath('code', 'four_eyes_required');
        $this->asUser($candidate->fresh())->postJson("/api/v1/language/settings/assignments/{$id}/decision", ['decision' => 'confirm'])
            ->assertForbidden();

        $this->asUser($confirmer)->postJson("/api/v1/language/settings/assignments/{$id}/decision", ['decision' => 'confirm'])
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.in_force', true);

        $decision()->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertTrue(AuditLog::where('event', 'language.assignment.confirmed')->where('auditable_id', $id)->exists());
    }

    public function test_revoked_or_expired_designation_and_bare_permission_confer_no_authority(): void
    {
        $this->withoutRehearsalRule();
        $this->previewAndCommit($this->coordinator(), $this->seedCsv())->assertOk();
        $manager = $this->settingsManager();
        $decide = fn (User $user, string $termId) => $this->asUser($user)->postJson(
            "/api/v1/language/variants/{$this->variant($termId, 'fr')->id}/decision", [
                'decision' => 'approve', 'revision' => $this->variant($termId, 'fr')->revision,
                'evidence' => 'Constitution FR', 'effective_date' => today()->toDateString(),
            ]);

        // A permission granted outside the register is not authority.
        $bare = $this->userWith(['language.term.view', 'language.term.view_working', 'language.term.review.fr']);
        $decide($bare, 'MTR-0003')->assertForbidden();

        $revoked = $this->reviewer(['fr']);
        $assignment = LanguageRoleAssignment::where('user_id', $revoked->id)->firstOrFail();
        $this->asUser($manager)->postJson("/api/v1/language/settings/assignments/{$assignment->id}/revoke", ['reason' => 'Left the Forum'])
            ->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->assertFalse($revoked->fresh()->hasDirectPermission('language.term.review.fr'));
        $decide($revoked->fresh(), 'MTR-0003')->assertForbidden();

        $expiring = $this->reviewer(['fr']);
        LanguageRoleAssignment::where('user_id', $expiring->id)->update(['ends_on' => today()->subDay()->toDateString()]);
        $decide($expiring, 'MTR-0004')->assertForbidden();
    }

    public function test_auditors_and_ict_admins_cannot_be_designated_or_manage_settings(): void
    {
        $manager = $this->settingsManager();
        $auditor = $this->makeUser('Internal Auditor', $this->tenant);

        $this->asUser($manager)->postJson('/api/v1/language/settings/assignments', [
            'user_id' => $auditor->id, 'role' => 'release_authority',
            'starts_on' => today()->toDateString(), 'reason' => 'Should be refused',
        ])->assertStatus(422)->assertJsonPath('code', 'ineligible_user');

        $ict = $this->makeUser('ICT Platform Administrator', $this->tenant);
        $ict->givePermissionTo('language.settings.manage');
        $this->asUser($ict)->postJson('/api/v1/language/settings/policies', $this->policyPayload())->assertForbidden();
    }

    public function test_reviewer_designation_needs_a_language_and_release_authority_has_none(): void
    {
        $manager = $this->settingsManager();
        $target = $this->userWith(['language.term.view']);

        $this->asUser($manager)->postJson('/api/v1/language/settings/assignments', [
            'user_id' => $target->id, 'role' => 'reviewer', 'starts_on' => today()->toDateString(), 'reason' => 'No language',
        ])->assertStatus(422)->assertJsonValidationErrors(['language']);
        $this->asUser($manager)->postJson('/api/v1/language/settings/assignments', [
            'user_id' => $target->id, 'role' => 'release_authority', 'language' => 'fr',
            'starts_on' => today()->toDateString(), 'reason' => 'Release with language',
        ])->assertStatus(422)->assertJsonValidationErrors(['language']);

        $this->proposeDesignation($manager, $target);
        $this->asUser($manager)->postJson('/api/v1/language/settings/assignments', [
            'user_id' => $target->id, 'role' => 'reviewer', 'language' => 'fr',
            'starts_on' => today()->toDateString(), 'reason' => 'Duplicate',
        ])->assertStatus(409)->assertJsonPath('code', 'duplicate_assignment');
    }

    public function test_rehearsal_is_required_by_default_and_leaves_no_trace(): void
    {
        $coordinator = $this->coordinator();
        $id = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $this->seedCsv()], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');
        $commit = fn () => $this->asUser($coordinator)
            ->postJson("/api/v1/language/imports/{$id}/commit", ['create_unknown_domains' => true]);

        $commit()->assertStatus(409)->assertJsonPath('code', 'rehearsal_required');

        $auditBefore = AuditLog::count();
        $this->asUser($coordinator)->postJson("/api/v1/language/imports/{$id}/rehearse", ['create_unknown_domains' => true])
            ->assertOk()
            ->assertJsonPath('data.rehearsal.result.ok', true)
            ->assertJsonPath('data.rehearsal.result.result.concepts_created', 80)
            ->assertJsonPath('data.rehearsal.current', true)
            ->assertJsonPath('data.status', 'previewed');

        $this->assertSame(0, TermConcept::where('tenant_id', $this->tenant->id)->count());
        $this->assertSame(0, TermVariant::where('tenant_id', $this->tenant->id)->count());
        // Only the rehearsal's own audit entry survives, not the simulated commit's.
        $this->assertSame(1, AuditLog::count() - $auditBefore);
        $this->assertTrue(AuditLog::where('event', 'language.import.rehearsed')->where('auditable_id', $id)->exists());

        $commit()->assertOk()->assertJsonPath('data.status', 'committed');
        $this->assertSame(80, TermConcept::where('tenant_id', $this->tenant->id)->count());

        $this->asUser($coordinator)->postJson("/api/v1/language/imports/{$id}/rehearse")
            ->assertStatus(409)->assertJsonPath('code', 'already_committed');
    }

    public function test_last_editor_of_a_draft_cannot_approve_it(): void
    {
        $author = $this->settingsManager();
        $editor = $this->settingsManager();
        $third = $this->settingsManager();
        $id = $this->draftPolicy($author);

        $this->asUser($editor)->putJson("/api/v1/language/settings/policies/{$id}", $this->policyPayload([
            'settings' => ['supplier_mfa_required' => false, 'approval_workflows' => null],
        ]))->assertOk()->assertJsonPath('data.updated_by', $editor->id)
            ->assertJsonPath('data.settings.approval_workflows.invoice', null)
            ->assertJsonPath('data.settings.supplier_mfa_required', false);

        $this->asUser($editor)->postJson("/api/v1/language/settings/policies/{$id}/approve")
            ->assertForbidden()->assertJsonPath('code', 'four_eyes_required');
        $this->asUser($third)->postJson("/api/v1/language/settings/policies/{$id}/approve")->assertOk();
        $this->asUser($third)->postJson("/api/v1/language/settings/policies/{$id}/discard")
            ->assertStatus(409)->assertJsonPath('code', 'not_draft');
    }

    public function test_lapsed_designation_cannot_be_confirmed_and_does_not_block_renewal(): void
    {
        $manager = $this->settingsManager();
        $confirmer = $this->settingsManager();
        $target = $this->userWith(['language.term.view']);

        $pending = $this->proposeDesignation($manager, $target, ['ends_on' => today()->toDateString()]);
        LanguageRoleAssignment::whereKey($pending)->update(['ends_on' => today()->subDay()->toDateString()]);
        $this->asUser($confirmer)->postJson("/api/v1/language/settings/assignments/{$pending}/decision", ['decision' => 'confirm'])
            ->assertStatus(422)->assertJsonPath('code', 'designation_expired');
        $this->asUser($confirmer)->postJson("/api/v1/language/settings/assignments/{$pending}/revoke", ['reason' => 'Superseded'])
            ->assertOk();

        $this->designate($target, LanguageRoleAssignment::ROLE_REVIEWER, 'pt');
        LanguageRoleAssignment::where('user_id', $target->id)->where('language', 'pt')
            ->update(['ends_on' => today()->subDay()->toDateString()]);
        $this->proposeDesignation($manager, $target, ['language' => 'pt']);
        $this->assertSame('revoked', LanguageRoleAssignment::where('user_id', $target->id)->where('language', 'pt')
            ->orderBy('id')->firstOrFail()->status);
        $this->assertFalse($target->fresh()->hasDirectPermission('language.term.review.pt'));
    }

    public function test_auditors_may_read_settings(): void
    {
        $auditor = $this->makeUser('Internal Auditor', $this->tenant);
        $auditor->givePermissionTo('language.settings.view');

        $this->asUser($auditor)->getJson('/api/v1/language/settings/policy')->assertOk();
        $this->asUser($auditor)->getJson('/api/v1/language/settings/assignments')->assertOk();
    }

    public function test_candidate_search_is_tenant_scoped_and_skips_ineligible_people(): void
    {
        $manager = $this->settingsManager();
        $eligible = $this->userWith(['language.term.view']);
        $eligible->forceFill(['name' => 'Amelia Translator'])->save();
        $auditor = $this->makeUser('Internal Auditor', $this->tenant);
        $auditor->forceFill(['name' => 'Amelia Auditor'])->save();
        $foreign = $this->makeUser('staff', Tenant::factory()->create());
        $foreign->forceFill(['name' => 'Amelia Elsewhere'])->save();

        $this->asUser($this->userWith(['language.settings.view']))
            ->getJson('/api/v1/language/settings/candidates?search=amelia')->assertForbidden();

        $ids = collect($this->asUser($manager)->getJson('/api/v1/language/settings/candidates?search=amelia')
            ->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$eligible->id], $ids);
    }

    public function test_settings_are_tenant_scoped(): void
    {
        $manager = $this->settingsManager();
        $id = $this->draftPolicy($manager);
        $otherManager = $this->userWith(['language.settings.view', 'language.settings.manage'], Tenant::factory()->create());

        $this->asUser($otherManager)->postJson("/api/v1/language/settings/policies/{$id}/approve")->assertNotFound();
        $this->asUser($otherManager)->getJson('/api/v1/language/settings/policies')->assertOk()->assertJsonCount(0, 'data');
    }
}
