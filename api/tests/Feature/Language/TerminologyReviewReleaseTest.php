<?php

namespace Tests\Feature\Language;

use App\Models\AuditLog;
use App\Models\Language\LanguageRoleAssignment;
use App\Models\Language\TermRelease;
use App\Models\Language\TermVariant;
use App\Models\Tenant;
use Illuminate\Database\QueryException;
use Tests\TestCase;

/**
 * Translation PRD §10–§11 — language review, immutable releases and the
 * approved-only register (MTR-03..MTR-06, MTR-09, IMP-05, IMP-06, AT-14, AT-15).
 */
class TerminologyReviewReleaseTest extends TestCase
{
    use LanguageTestHelpers;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->withoutRehearsalRule();
        $this->previewAndCommit($this->coordinator(), $this->seedCsv())->assertOk();
    }

    private function decide(TermVariant $variant, $user, array $overrides = [])
    {
        return $this->asUser($user)->postJson("/api/v1/language/variants/{$variant->id}/decision", array_merge([
            'decision' => 'approve',
            'revision' => $variant->revision,
            'evidence' => 'Official FR Constitution, Art. 11',
            'reason' => 'Verified',
            'effective_date' => now()->toDateString(),
        ], $overrides));
    }

    public function test_reviewer_needs_the_permission_for_that_language(): void
    {
        $this->decide($this->variant('MTR-0003', 'pt'), $this->reviewer(['fr']))->assertForbidden();
        $this->decide($this->variant('MTR-0003', 'fr'), $this->reviewer(['fr']))->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_author_cannot_approve_their_own_value(): void
    {
        $author = $this->designate($this->userWith(['language.term.view', 'language.term.view_working', 'language.term.propose']),
            LanguageRoleAssignment::ROLE_REVIEWER, 'fr');
        $concept = $this->variant('MTR-0003', 'fr')->concept;

        $id = $this->asUser($author)->postJson('/api/v1/language/term-proposals', [
            'concept_id' => $concept->id, 'language' => 'fr', 'form' => 'Assemblée plénière du Forum',
            'reason' => 'Matches 2023 Constitution FR edition', 'cited_passage' => 'Art. 11',
        ])->assertCreated()->json('data.id');

        $this->decide(TermVariant::findOrFail($id), $author)->assertForbidden()
            ->assertJsonPath('code', 'author_cannot_review');

        // The importer authored the seed values, so the importer cannot approve them either.
        $importer = TermVariant::where('language', 'fr')->firstOrFail()->creator;
        $this->designate($importer, LanguageRoleAssignment::ROLE_REVIEWER, 'fr');
        $this->decide($this->variant('MTR-0004', 'fr'), $importer)->assertForbidden();
    }

    public function test_system_admin_does_not_gain_approval_rights(): void
    {
        $admin = $this->makeAdmin($this->tenant);

        $this->decide($this->variant('MTR-0003', 'fr'), $admin)->assertForbidden();
        $this->asUser($admin)->postJson('/api/v1/language/releases', ['label' => 'x'])->assertForbidden();
    }

    public function test_approval_needs_evidence_and_rejection_needs_reason(): void
    {
        $reviewer = $this->reviewer(['fr']);
        $this->decide($this->variant('MTR-0003', 'fr'), $reviewer, ['evidence' => ''])->assertStatus(422);
        $this->decide($this->variant('MTR-0003', 'fr'), $reviewer, ['decision' => 'reject', 'reason' => ''])->assertStatus(422);
        $this->decide($this->variant('MTR-0003', 'fr'), $reviewer, ['decision' => 'reject', 'reason' => 'Wrong body name'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    public function test_stale_revision_is_refused(): void
    {
        $variant = $this->variant('MTR-0003', 'fr');
        $this->decide($variant, $this->reviewer(['fr']), ['revision' => $variant->revision + 5])
            ->assertStatus(409);
    }

    public function test_release_contains_only_approved_values_per_language(): void
    {
        // AT-14: FR approved, PT draft → only FR is institutional.
        $this->approve('MTR-0003', 'fr', $this->reviewer(['fr']));

        $release = $this->asUser($this->releaseAuthority())->postJson('/api/v1/language/releases', ['label' => 'v1.0 pilot'])
            ->assertCreated()
            ->assertJsonPath('data.release_number', 1)
            ->assertJsonPath('data.entry_count', 1);
        $this->assertSame(64, strlen($release->json('data.manifest_hash')));

        $terms = $this->asUser($this->userWith(['language.term.view']))->getJson('/api/v1/language/terms')
            ->assertOk()
            ->assertJsonPath('meta.scope', 'approved')
            ->assertJsonPath('meta.release_number', 1);
        $this->assertSame([['external_id' => 'MTR-0003', 'language' => 'fr', 'form' => 'Assemblée plénière']],
            collect($terms->json('data'))->map(fn ($t) => ['external_id' => $t['external_id'], 'language' => $t['language'], 'form' => $t['form']])->all());
    }

    public function test_publishing_with_nothing_approved_is_refused(): void
    {
        $this->asUser($this->releaseAuthority())->postJson('/api/v1/language/releases', ['label' => 'empty'])
            ->assertStatus(422);
    }

    public function test_earlier_release_is_immutable_and_rollback_issues_a_new_release(): void
    {
        $authority = $this->releaseAuthority();
        $reviewer = $this->reviewer(['fr', 'pt']);
        $this->approve('MTR-0003', 'fr', $reviewer);
        $r1 = $this->asUser($authority)->postJson('/api/v1/language/releases', ['label' => 'r1'])->assertCreated()->json('data');

        // Later approvals change nothing in release 1.
        $this->approve('MTR-0003', 'pt', $reviewer);
        $proposal = $this->asUser($this->coordinator())->postJson('/api/v1/language/term-proposals', [
            'concept_id' => $this->variant('MTR-0004', 'fr')->concept_id, 'language' => 'fr', 'form' => 'Comité exécutif du Forum',
            'reason' => 'Official name', 'cited_passage' => 'Art. 12',
        ])->assertCreated()->json('data.id');
        $this->decide(TermVariant::findOrFail($proposal), $reviewer)->assertOk();
        $r2 = $this->asUser($authority)->postJson('/api/v1/language/releases', ['label' => 'r2'])->assertCreated()->json('data');
        $this->assertSame(3, $r2['entry_count']);

        $this->assertSame(1, TermRelease::findOrFail($r1['id'])->entries()->count());
        $this->assertSame($r1['manifest_hash'], TermRelease::findOrFail($r1['id'])->manifest_hash);

        // Releases cannot be edited at the model layer.
        try {
            TermRelease::findOrFail($r1['id'])->update(['label' => 'tampered']);
            $this->fail('Release update should be refused.');
        } catch (\LogicException $e) {
            $this->assertSame('Terminology releases are immutable.', $e->getMessage());
        }
        $this->assertSame('r1', TermRelease::findOrFail($r1['id'])->label);

        // AT-15 / IMP-06: rollback to r1 issues release 3 with r1's content.
        $r3 = $this->asUser($authority)->postJson('/api/v1/language/releases', [
            'label' => 'rollback to r1', 'rollback_to_release_id' => $r1['id'], 'notes' => 'PT value disputed',
        ])->assertCreated()->json('data');
        $this->assertSame(3, $r3['release_number']);
        $this->assertSame($r1['id'], $r3['rollback_of_release_id']);
        $this->assertSame(1, $r3['entry_count']);
        $this->assertSame(3, TermRelease::count());
        $this->assertTrue(AuditLog::where('event', 'language.release.rolled_back')->exists());

        // The rolled-back values are withdrawn from the working register, so the next
        // ordinary release does not silently re-publish them.
        $r4 = $this->asUser($authority)->postJson('/api/v1/language/releases', ['label' => 'r4'])->assertCreated()->json('data');
        $this->assertSame(1, $r4['entry_count']);
    }

    public function test_search_is_accent_and_case_insensitive_and_keeps_original_strings(): void
    {
        $reviewer = $this->reviewer(['fr', 'pt']);
        $this->approve('MTR-0001', 'fr', $reviewer);
        $this->approve('MTR-0001', 'pt', $reviewer);
        $this->asUser($this->releaseAuthority())->postJson('/api/v1/language/releases', ['label' => 'r1'])->assertCreated();
        $viewer = $this->userWith(['language.term.view']);

        $forms = fn (string $q) => collect($this->asUser($viewer)->getJson('/api/v1/language/terms?q='.urlencode($q))->assertOk()->json('data'))->pluck('form')->sort()->values()->all();

        $this->assertSame(['Fórum Parlamentar da SADC'], $forms('FORUM PARLAMENTAR'));
        $this->assertSame(['Forum parlementaire de la SADC', 'Fórum Parlamentar da SADC'], $forms('fórum'));
        $this->assertSame([], $forms('Assembleia'));
    }

    public function test_working_register_needs_its_own_permission_and_labels_drafts(): void
    {
        $this->asUser($this->userWith(['language.term.view']))->getJson('/api/v1/language/terms?scope=working')->assertForbidden();

        $res = $this->asUser($this->coordinator())->getJson('/api/v1/language/terms?scope=working&q=plenary')
            ->assertOk()->assertJsonPath('meta.scope', 'working');
        $this->assertSame(['draft'], collect($res->json('data'))->pluck('status')->unique()->values()->all());
    }

    public function test_approved_register_is_empty_before_any_release(): void
    {
        $this->asUser($this->userWith(['language.term.view']))->getJson('/api/v1/language/terms')
            ->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.release_number', null);
    }

    public function test_proposal_enters_review_queue_without_changing_the_published_value(): void
    {
        $this->approve('MTR-0003', 'fr', $this->reviewer(['fr']));
        $this->asUser($this->releaseAuthority())->postJson('/api/v1/language/releases', ['label' => 'r1'])->assertCreated();

        $translator = $this->userWith(['language.term.view', 'language.term.propose']);
        $this->asUser($translator)->postJson('/api/v1/language/term-proposals', [
            'concept_id' => $this->variant('MTR-0003', 'pt')->concept_id, 'language' => 'fr', 'form' => 'Assemblée générale',
            'reason' => 'Used in 2024 communiqué', 'cited_passage' => 'Communiqué 2024 §3',
        ])->assertCreated()->assertJsonPath('data.status', 'submitted');

        $queue = $this->asUser($this->reviewer(['fr']))->getJson('/api/v1/language/review-queue?language=fr')->assertOk();
        $this->assertContains('Assemblée générale', collect($queue->json('data'))->pluck('form')->all());

        $published = collect($this->asUser($translator)->getJson('/api/v1/language/terms')->json('data'))->pluck('form')->all();
        $this->assertSame(['Assemblée plénière'], $published);
    }

    public function test_release_export_escapes_formula_injection(): void
    {
        $proposal = $this->asUser($this->coordinator())->postJson('/api/v1/language/term-proposals', [
            'concept_id' => $this->variant('MTR-0003', 'fr')->concept_id, 'language' => 'fr', 'form' => '=cmd|calc',
            'reason' => 'payload', 'cited_passage' => 'n/a',
        ])->assertCreated()->json('data.id');
        $this->decide(TermVariant::findOrFail($proposal), $this->reviewer(['fr']))->assertOk();
        $release = $this->asUser($this->releaseAuthority())->postJson('/api/v1/language/releases', ['label' => 'r1'])->assertCreated()->json('data.id');

        $csv = $this->asUser($this->releaseAuthority())->get("/api/v1/language/releases/{$release}/export?format=csv")
            ->assertOk()->streamedContent();
        $this->assertStringContainsString("'=cmd|calc", $csv);
        $this->assertStringContainsString('release_number', $csv);

        $this->asUser($this->releaseAuthority())->get("/api/v1/language/releases/{$release}/export?format=xlsx")
            ->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->asUser($this->userWith(['language.term.view']))->get("/api/v1/language/releases/{$release}/export?format=csv")
            ->assertForbidden();
    }

    public function test_auditor_cannot_review_even_when_granted(): void
    {
        $auditor = $this->makeUser('Internal Auditor', $this->tenant);
        $auditor->givePermissionTo('language.term.import');
        $this->designate($auditor, LanguageRoleAssignment::ROLE_REVIEWER, 'fr');
        $this->designate($auditor, LanguageRoleAssignment::ROLE_RELEASE_AUTHORITY);

        $this->decide($this->variant('MTR-0003', 'fr'), $auditor)->assertForbidden();
        $this->asUser($auditor)->postJson('/api/v1/language/releases', ['label' => 'x'])->assertForbidden();
        $this->asUser($auditor)->post('/api/v1/language/imports/preview', ['file' => $this->seedCsv()], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_approving_an_alternative_keeps_other_alternatives(): void
    {
        $coordinator = $this->coordinator();
        $reviewer = $this->reviewer(['fr']);
        $conceptId = $this->variant('MTR-0049', 'fr')->concept_id;
        $ids = collect(['Droits humains', 'Droits de la personne'])->map(fn ($form) => $this->asUser($coordinator)->postJson('/api/v1/language/term-proposals', [
            'concept_id' => $conceptId, 'language' => 'fr', 'form' => $form, 'variant_type' => 'alternative',
            'reason' => 'Usage', 'cited_passage' => 'n/a',
        ])->assertCreated()->json('data.id'));

        foreach ($ids as $id) {
            $this->decide(TermVariant::findOrFail($id), $reviewer)->assertOk();
        }

        $this->assertSame(['approved', 'approved'], TermVariant::whereIn('id', $ids)->pluck('status')->all());
    }

    public function test_database_allows_one_approved_preferred_value(): void
    {
        $this->approve('MTR-0003', 'fr', $this->reviewer(['fr']));
        $approved = TermVariant::where('status', 'approved')->firstOrFail();

        $this->expectException(QueryException::class);
        TermVariant::create(array_merge($approved->only([
            'tenant_id', 'concept_id', 'language', 'variant_type', 'created_by',
        ]), ['form' => 'Other', 'normalized_form' => 'other', 'status' => 'approved', 'revision' => 99]));
    }

    public function test_export_hides_evidence_without_working_access(): void
    {
        $this->approve('MTR-0003', 'fr', $this->reviewer(['fr']));
        $release = $this->asUser($this->releaseAuthority())->postJson('/api/v1/language/releases', ['label' => 'r1'])->assertCreated()->json('data.id');

        $exportOnly = $this->userWith(['language.term.view', 'language.term.export']);
        $csv = $this->asUser($exportOnly)->get("/api/v1/language/releases/{$release}/export?format=csv")->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Constitution (FR)', $csv);
        $this->assertStringContainsString('Assemblée plénière', $csv);
        $this->assertTrue(AuditLog::where('event', 'language.release.exported')->exists());
    }

    public function test_submit_requires_authorship_or_coordination(): void
    {
        $proposer = $this->userWith(['language.term.view', 'language.term.propose']);
        $draft = $this->variant('MTR-0003', 'fr');

        $this->asUser($proposer)->postJson("/api/v1/language/variants/{$draft->id}/submit")->assertForbidden();
        $this->asUser($this->coordinator())->postJson("/api/v1/language/variants/{$draft->id}/submit")
            ->assertOk()->assertJsonPath('data.status', 'submitted');
    }

    public function test_decisions_are_audited_with_previous_and_new_state(): void
    {
        $variant = $this->variant('MTR-0003', 'fr');
        $this->decide($variant, $this->reviewer(['fr']))->assertOk();

        $log = AuditLog::where('event', 'language.variant.approved')->where('auditable_id', $variant->id)->firstOrFail();
        $this->assertSame('draft', $log->old_values['status']);
        $this->assertSame('approved', $log->new_values['status']);
    }
}
