<?php

namespace Tests\Feature\Language;

use App\Models\Language\TermConcept;
use App\Models\Language\TermDomain;
use App\Models\Language\TermImport;
use App\Models\Language\TermVariant;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Translation PRD §11 — master-file import (IMP-01..IMP-04, AT-13, AT-15).
 * Uses the real v0.1 seed assets in tests/Fixtures/language.
 */
class TerminologyImportTest extends TestCase
{
    use LanguageTestHelpers;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->withoutRehearsalRule();
    }

    public function test_preview_of_seed_csv_classifies_80_new_rows_and_changes_nothing(): void
    {
        $coordinator = $this->coordinator();

        $res = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $this->seedCsv()], ['Accept' => 'application/json'])
            ->assertCreated();

        $res->assertJsonPath('data.status', 'previewed')
            ->assertJsonPath('data.summary.total', 80)
            ->assertJsonPath('data.summary.new', 80)
            ->assertJsonPath('data.summary.invalid', 0);
        $this->assertCount(5, $res->json('data.unknown_domains'));

        // IMP-02: preview writes nothing to the register.
        $this->assertSame(0, TermConcept::count());
        $this->assertSame(0, TermVariant::count());
        $this->assertSame(0, TermDomain::count());
    }

    public function test_commit_imports_80_concepts_with_every_value_left_draft(): void
    {
        $coordinator = $this->coordinator();
        $import = $this->previewAndCommit($coordinator, $this->seedCsv());

        $import->assertOk()->assertJsonPath('data.status', 'committed')
            ->assertJsonPath('data.result.concepts_created', 80);

        $this->assertSame(80, TermConcept::where('tenant_id', $this->tenant->id)->count());
        // 80 EN + 80 FR + 80 PT values (PRD §11: 160 draft FR/PT values plus the EN concept labels).
        $this->assertSame(160, TermVariant::whereIn('language', ['fr', 'pt'])->count());
        $this->assertSame(80, TermVariant::where('language', 'en')->count());
        $this->assertSame(0, TermVariant::where('status', '!=', 'draft')->count());
        $this->assertSame(0, TermVariant::whereNotNull('reviewed_by')->count());

        // Unicode preserved exactly.
        $concept = TermConcept::where('external_id', 'MTR-0002')->firstOrFail();
        $this->assertSame(
            'Communauté de développement de l’Afrique australe',
            $concept->variants()->where('language', 'fr')->value('form')
        );
    }

    public function test_recommitting_or_reimporting_the_same_file_does_not_duplicate(): void
    {
        $coordinator = $this->coordinator();
        $first = $this->previewAndCommit($coordinator, $this->seedCsv())->assertOk();

        // Same import committed again returns the same result, applies nothing.
        $this->asUser($coordinator)
            ->postJson("/api/v1/language/imports/{$first->json('data.id')}/commit", ['create_unknown_domains' => true])
            ->assertOk()->assertJsonPath('data.status', 'committed');

        // A fresh preview of the identical file is entirely unchanged.
        $preview = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $this->seedCsv()], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.summary.unchanged', 80)
            ->assertJsonPath('data.summary.new', 0);
        $this->asUser($coordinator)
            ->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit")
            ->assertOk();

        $this->assertSame(80, TermConcept::count());
        $this->assertSame(240, TermVariant::count());
    }

    public function test_xlsx_import_reads_only_the_master_terms_sheet(): void
    {
        $coordinator = $this->coordinator();

        $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $this->seedXlsx()], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.file_type', 'xlsx')
            ->assertJsonPath('data.summary.total', 80)
            ->assertJsonPath('data.summary.new', 80);
    }

    public function test_claimed_approval_in_file_stays_draft_and_keeps_name_as_history_only(): void
    {
        $coordinator = $this->coordinator();
        $csv = $this->csv([
            ['MTR-9001', 'Legal and policy', 'Treaty', 'Traité', 'Tratado', 'Approved', 'Draft', '', 'Constitution', 'Doc p.3', '', 'Jane Doe', '', '1'],
        ]);

        $preview = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $csv], ['Accept' => 'application/json'])
            ->assertCreated();
        $codes = collect($preview->json('data.rows.0.issues'))->pluck('code')->all();
        $this->assertContains('claimed_approval_not_trusted', $codes);

        $this->asUser($coordinator)
            ->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit", ['create_unknown_domains' => true])
            ->assertOk();

        $fr = TermVariant::where('language', 'fr')->firstOrFail();
        $this->assertSame('draft', $fr->status);
        $this->assertNull($fr->reviewed_by);
        $this->assertSame('Jane Doe', $fr->legacy_approved_by);
        $this->assertSame('Approved', $fr->legacy_status);
        $this->assertSame('Doc p.3', $fr->evidence);
    }

    public function test_invalid_rows_are_reported_and_skipped(): void
    {
        $coordinator = $this->coordinator();
        $csv = $this->csv([
            ['MTR-0001', 'Legal and policy', 'A', 'A', 'A', 'Draft', 'Draft', '', '', '', '', '', '', '1'],
            ['MTR-0001', 'Legal and policy', 'B', 'B', 'B', 'Draft', 'Draft', '', '', '', '', '', '', '1'],
            ['', 'Legal and policy', 'C', 'C', 'C', 'Draft', 'Draft', '', '', '', '', '', '', '1'],
            ['MTR-0003', 'Legal and policy', '', 'D', 'D', 'Draft', 'Draft', '', '', '', '', '', '', '1'],
            ['MTR-0004', 'Legal and policy', 'E', 'E', 'E', 'Draft', 'Draft', '', '', '', '', '', '', 'x'],
            ['MTR-0005', '', 'F', 'F', 'F', 'Draft', 'Draft', '', '', '', '', '', '', '1'],
            ['MTR-0006', 'Legal and policy', 'G', 'G', 'G', 'Draft', 'Draft', '', '', '', '', '', '', '1'],
        ]);

        $preview = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $csv], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.summary.invalid', 6)
            ->assertJsonPath('data.summary.new', 1);

        $codes = collect($preview->json('data.rows'))->flatMap(fn ($r) => collect($r['issues'])->pluck('code'))->unique()->values()->all();
        foreach (['duplicate_term_id', 'missing_term_id', 'missing_en', 'invalid_revision', 'missing_domain'] as $code) {
            $this->assertContains($code, $codes);
        }

        $this->asUser($coordinator)
            ->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit", ['create_unknown_domains' => true])
            ->assertOk()->assertJsonPath('data.result.concepts_created', 1)
            ->assertJsonPath('data.result.rows_skipped_invalid', 6);
        $this->assertSame(['MTR-0006'], TermConcept::pluck('external_id')->all());
    }

    public function test_file_with_missing_required_column_is_rejected(): void
    {
        $file = UploadedFile::fake()->createWithContent('terms.csv', "term_id,domain,en\nMTR-1,X,Y\n");

        $this->asUser($this->coordinator())
            ->post('/api/v1/language/imports/preview', ['file' => $file], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('errors.file.0', fn ($m) => str_contains($m, 'fr_status'));
        $this->assertSame(0, TermImport::count());
    }

    public function test_non_utf8_csv_and_disguised_binary_are_rejected(): void
    {
        $coordinator = $this->coordinator();
        $latin1 = mb_convert_encoding($this->csvString([
            ['MTR-1', 'D', 'Fórum', 'Fórum', 'Fórum', 'Draft', 'Draft', '', '', '', '', '', '', '1'],
        ]), 'ISO-8859-1', 'UTF-8');

        $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => UploadedFile::fake()->createWithContent('t.csv', $latin1)], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => UploadedFile::fake()->createWithContent('t.xlsx', 'not a zip at all')], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_unknown_domains_must_be_created_explicitly(): void
    {
        $coordinator = $this->coordinator();
        $preview = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $this->seedCsv()], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->asUser($coordinator)
            ->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit")
            ->assertStatus(422)
            ->assertJsonPath('code', 'unknown_domains');
        $this->assertSame(0, TermConcept::count());
    }

    public function test_conflicting_import_creates_candidate_and_never_overwrites_approved_value(): void
    {
        $coordinator = $this->coordinator();
        $this->previewAndCommit($coordinator, $this->seedCsv())->assertOk();

        $approved = $this->approve('MTR-0003', 'fr', $this->reviewer(['fr']));
        $this->assertSame('Assemblée plénière', $approved->form);

        $changed = $this->csv([
            ['MTR-0003', 'Institution and governance', 'Plenary Assembly', 'Assemblée générale', 'Assembleia Plenária', 'Draft', 'Draft', '', 'Constitution, Article 11', '', '', '', '', '2'],
        ]);
        $preview = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $changed], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.summary.conflicting', 1);

        $this->asUser($coordinator)->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit")->assertOk();

        $this->assertSame('approved', $approved->fresh()->status);
        $candidate = TermVariant::where('concept_id', $approved->concept_id)->where('language', 'fr')
            ->where('form', 'Assemblée générale')->firstOrFail();
        $this->assertSame('draft', $candidate->status);
        $this->assertSame($approved->id, $candidate->conflicts_with_variant_id);
    }

    public function test_changed_draft_value_creates_new_revision_and_keeps_the_old_one(): void
    {
        $coordinator = $this->coordinator();
        $this->previewAndCommit($coordinator, $this->seedCsv())->assertOk();
        $old = TermVariant::whereHas('concept', fn ($q) => $q->where('external_id', 'MTR-0005'))->where('language', 'pt')->firstOrFail();

        $changed = $this->csv([
            ['MTR-0005', 'Institution and governance', 'Secretariat', 'Secrétariat', 'Secretariado-Geral', 'Draft', 'Draft', '', 'Constitution, Article 14', '', '', '', '', '2'],
        ]);
        $preview = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $changed], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.summary.changed', 1);
        $this->asUser($coordinator)->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit")->assertOk();

        $this->assertSame('superseded', $old->fresh()->status);
        $this->assertSame('Secretariado', $old->fresh()->form);
        $new = TermVariant::where('concept_id', $old->concept_id)->where('language', 'pt')->where('status', 'draft')->firstOrFail();
        $this->assertSame('Secretariado-Geral', $new->form);
        $this->assertSame($old->revision + 1, $new->revision);
    }

    public function test_commit_is_refused_when_register_changed_after_preview(): void
    {
        $coordinator = $this->coordinator();
        $stale = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $this->seedCsv()], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->previewAndCommit($coordinator, $this->seedCsv())->assertOk();

        $this->asUser($coordinator)
            ->postJson("/api/v1/language/imports/{$stale->json('data.id')}/commit", ['create_unknown_domains' => true])
            ->assertStatus(409)
            ->assertJsonPath('code', 'register_changed');
    }

    public function test_import_requires_permission_and_is_tenant_scoped(): void
    {
        [$staff] = $this->asStaff($this->tenant);
        $staff->post('/api/v1/language/imports/preview', ['file' => $this->seedCsv()], ['Accept' => 'application/json'])
            ->assertForbidden();

        $preview = $this->asUser($this->coordinator())
            ->post('/api/v1/language/imports/preview', ['file' => $this->seedCsv()], ['Accept' => 'application/json'])
            ->assertCreated();

        $otherTenantCoordinator = $this->coordinator(Tenant::factory()->create());
        $this->asUser($otherTenantCoordinator)
            ->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit", ['create_unknown_domains' => true])
            ->assertNotFound();
        $this->asUser($otherTenantCoordinator)->getJson("/api/v1/language/imports/{$preview->json('data.id')}")->assertNotFound();
    }

    public function test_reimport_after_rejection_creates_nothing(): void
    {
        $coordinator = $this->coordinator();
        $this->previewAndCommit($coordinator, $this->seedCsv())->assertOk();
        $reviewer = $this->reviewer(['fr']);
        $this->approve('MTR-0003', 'fr', $reviewer);

        $changed = $this->csv([
            ['MTR-0003', 'Institution and governance', 'Plenary Assembly', 'Assemblée générale', 'Assembleia Plenária', 'Draft', 'Draft', '', 'Constitution, Article 11', '', '', '', '', '2'],
        ]);
        $preview = $this->asUser($coordinator)->post('/api/v1/language/imports/preview', ['file' => $changed], ['Accept' => 'application/json'])->assertCreated();
        $this->asUser($coordinator)->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit")->assertOk();
        $candidate = $this->variant('MTR-0003', 'fr');
        $this->asUser($reviewer)->postJson("/api/v1/language/variants/{$candidate->id}/decision", [
            'decision' => 'reject', 'revision' => $candidate->revision, 'reason' => 'Not the official name',
        ])->assertOk();
        $before = TermVariant::count();

        // The identical file again: the rejected candidate is not re-staged.
        $again = $this->csv([
            ['MTR-0003', 'Institution and governance', 'Plenary Assembly', 'Assemblée générale', 'Assembleia Plenária', 'Draft', 'Draft', '', 'Constitution, Article 11', '', '', '', '', '2'],
        ]);
        $preview = $this->asUser($coordinator)->post('/api/v1/language/imports/preview', ['file' => $again], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.summary.unchanged', 1);
        $this->assertContains('previously_decided', collect($preview->json('data.rows.0.issues'))->pluck('code')->all());
        $this->asUser($coordinator)->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit")->assertOk();
        $this->assertSame($before, TermVariant::count());
    }

    public function test_metadata_change_on_approved_concept_is_not_applied(): void
    {
        $coordinator = $this->coordinator();
        $this->previewAndCommit($coordinator, $this->seedCsv())->assertOk();
        $this->approve('MTR-0003', 'fr', $this->reviewer(['fr']));

        $changed = $this->csv([
            ['MTR-0003', 'Institution and governance', 'Plenary Assembly', 'Assemblée plénière', 'Assembleia Plenária', 'Draft', 'Draft', 'Rewritten note', 'Constitution, Article 11', '', '', '', '', '2'],
        ]);
        $preview = $this->asUser($coordinator)->post('/api/v1/language/imports/preview', ['file' => $changed], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.summary.conflicting', 1);
        $this->assertContains('metadata_change_requires_review', collect($preview->json('data.rows.0.issues'))->pluck('code')->all());
        $this->asUser($coordinator)->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit")->assertOk();

        $this->assertNull(TermConcept::where('external_id', 'MTR-0003')->value('usage_note'));
    }

    public function test_import_does_not_supersede_a_submitted_proposal(): void
    {
        $coordinator = $this->coordinator();
        $this->previewAndCommit($coordinator, $this->seedCsv())->assertOk();
        $translator = $this->userWith(['language.term.view', 'language.term.propose']);
        $concept = TermConcept::where('external_id', 'MTR-0005')->firstOrFail();
        // Reject the imported PT draft so the translator's proposal is the only pending value.
        $draft = $this->variant('MTR-0005', 'pt');
        $this->asUser($this->reviewer(['pt']))->postJson("/api/v1/language/variants/{$draft->id}/decision", [
            'decision' => 'reject', 'revision' => $draft->revision, 'reason' => 'Check orthography',
        ])->assertOk();
        $proposalId = $this->asUser($translator)->postJson('/api/v1/language/term-proposals', [
            'concept_id' => $concept->id, 'language' => 'pt', 'form' => 'Secretariado do Fórum',
            'reason' => 'Official', 'cited_passage' => 'Art. 14',
        ])->assertCreated()->json('data.id');

        $changed = $this->csv([
            ['MTR-0005', 'Institution and governance', 'Secretariat', 'Secrétariat', 'Secretariado-Geral', 'Draft', 'Draft', '', 'Constitution, Article 14', '', '', '', '', '2'],
        ]);
        $preview = $this->asUser($coordinator)->post('/api/v1/language/imports/preview', ['file' => $changed], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.summary.conflicting', 1);
        $this->asUser($coordinator)->postJson("/api/v1/language/imports/{$preview->json('data.id')}/commit")->assertOk();

        $this->assertSame('submitted', TermVariant::findOrFail($proposalId)->status);
        $this->assertSame($proposalId, TermVariant::where('form', 'Secretariado-Geral')->value('conflicts_with_variant_id'));
    }

    public function test_sparse_workbook_is_read_within_bounds(): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Master Terms');
        $sheet->fromArray([self::HEADER, ['MTR-1', 'Legal and policy', 'Treaty', 'Traité', 'Tratado', 'Draft', 'Draft', '', '', '', '', '', '', '1']]);
        $sheet->setCellValue('XFD1048576', 'x');
        $path = tempnam(sys_get_temp_dir(), 'tls').'.xlsx';
        (new Xlsx($book))->save($path);

        $started = microtime(true);
        $this->asUser($this->coordinator())
            ->post('/api/v1/language/imports/preview', ['file' => UploadedFile::fake()->createWithContent('sparse.xlsx', file_get_contents($path))], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.summary.total', 1);
        $this->assertLessThan(20, microtime(true) - $started);
        @unlink($path);
    }

    public function test_routes_are_hidden_while_the_feature_flag_is_off(): void
    {
        config(['language_services.enabled' => false]);

        $this->asUser($this->coordinator())->getJson('/api/v1/language/terms')->assertNotFound();
        $this->asUser($this->coordinator())
            ->post('/api/v1/language/imports/preview', ['file' => $this->seedCsv()], ['Accept' => 'application/json'])
            ->assertNotFound();
        $this->assertSame(0, TermImport::count());
    }

    public function test_error_report_lists_issues_and_neutralises_formula_payloads(): void
    {
        $coordinator = $this->coordinator();
        $csv = $this->csv([
            ['=HYPERLINK("http://evil")', 'Legal and policy', 'X', 'X', 'X', 'Draft', 'Draft', '', '', '', '', '', '', '1'],
        ]);
        $preview = $this->asUser($coordinator)
            ->post('/api/v1/language/imports/preview', ['file' => $csv], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.summary.invalid', 1);

        $report = $this->asUser($coordinator)->get("/api/v1/language/imports/{$preview->json('data.id')}/errors")->assertOk();
        $body = $report->streamedContent();
        $this->assertStringContainsString('invalid_term_id', $body);
        $this->assertStringNotContainsString(',=HYPERLINK', $body);
        $this->assertStringContainsString("'=HYPERLINK", $body);
    }
}
