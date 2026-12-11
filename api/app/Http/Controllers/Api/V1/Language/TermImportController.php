<?php

namespace App\Http\Controllers\Api\V1\Language;

use App\Http\Controllers\Controller;
use App\Models\Language\TermImport;
use App\Modules\Language\Services\TermImportService;
use App\Modules\Language\Support\LanguageAuthority;
use App\Modules\Language\Support\TermText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Master Terms import: dry-run preview, error report, explicit commit (Translation PRD §11). */
class TermImportController extends Controller
{
    public function __construct(
        private readonly TermImportService $imports,
        private readonly LanguageAuthority $authority,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.import');

        $imports = TermImport::where('tenant_id', $request->user()->tenant_id)
            ->latest('id')
            ->paginate(min((int) $request->integer('per_page', 25), 100),
                ['id', 'original_filename', 'file_type', 'input_hash', 'status', 'summary', 'result', 'created_by', 'committed_by', 'committed_at', 'created_at']);

        return response()->json($imports);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.import');
        $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('language_services.import.max_file_kb')],
        ]);

        $import = $this->imports->preview($request->user(), $request->file('file'));

        return response()->json(['message' => 'Import previewed. Nothing has been changed yet.', 'data' => $this->present($import)], 201);
    }

    public function show(Request $request, int $import): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.import');

        return response()->json(['data' => $this->present($this->find($request, $import))]);
    }

    public function commit(Request $request, int $import): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.import');
        $data = $request->validate(['create_unknown_domains' => ['sometimes', 'boolean']]);
        $record = $this->find($request, $import);

        $record = $this->imports->commit($request->user(), $record, (bool) ($data['create_unknown_domains'] ?? false));

        return response()->json(['message' => 'Import committed. Every imported value is a draft awaiting language review.', 'data' => $this->present($record)]);
    }

    /** Full commit inside a rolled-back transaction: the stand-in for a staging rehearsal. */
    public function rehearse(Request $request, int $import): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.import');
        $data = $request->validate(['create_unknown_domains' => ['sometimes', 'boolean']]);
        $record = $this->find($request, $import);

        $record = $this->imports->rehearse($request->user(), $record, (bool) ($data['create_unknown_domains'] ?? false));

        return response()->json([
            'message' => ($record->rehearsal_result['ok'] ?? false)
                ? 'Rehearsal succeeded. Nothing was saved; you can now commit.'
                : 'Rehearsal failed. Nothing was saved.',
            'data' => $this->present($record),
        ]);
    }

    /** IMP-02: downloadable row-level error and warning report. */
    public function errors(Request $request, int $import): StreamedResponse
    {
        $this->authority->authorize($request->user(), 'language.term.import');
        $record = $this->find($request, $import);

        return response()->streamDownload(function () use ($record): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['row', 'term_id', 'classification', 'severity', 'field', 'code', 'message'], escape: '');
            foreach ($record->rows as $row) {
                foreach ($row['issues'] as $issue) {
                    fputcsv($out, array_map([TermText::class, 'csvCell'], [
                        $row['row'], $row['term_id'], $row['classification'],
                        $issue['severity'], $issue['field'], $issue['code'], $issue['message'],
                    ]), escape: '');
                }
            }
            fclose($out);
        }, "terminology-import-{$record->id}-issues.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function find(Request $request, int $id): TermImport
    {
        return TermImport::where('tenant_id', $request->user()->tenant_id)->findOrFail($id);
    }

    private function present(TermImport $import): array
    {
        return [
            'id' => $import->id,
            'original_filename' => $import->original_filename,
            'file_type' => $import->file_type,
            'input_hash' => $import->input_hash,
            'status' => $import->status,
            'summary' => $import->summary,
            'unknown_domains' => $import->unknown_domains,
            'result' => $import->result,
            'rows' => array_map(fn (array $r) => array_diff_key($r, ['values' => true]) + [
                'en' => $r['values']['en'], 'fr' => $r['values']['fr'], 'pt' => $r['values']['pt'],
            ], $import->rows),
            'created_by' => $import->created_by,
            'committed_by' => $import->committed_by,
            'committed_at' => $import->committed_at?->toIso8601String(),
            'rehearsal' => $import->rehearsed_at ? [
                'result' => $import->rehearsal_result,
                'current' => $import->rehearsed_plan_hash !== null && hash_equals($import->rehearsed_plan_hash, $import->plan_hash),
                'rehearsed_by' => $import->rehearsed_by,
                'rehearsed_at' => $import->rehearsed_at->toIso8601String(),
            ] : null,
            'created_at' => $import->created_at?->toIso8601String(),
        ];
    }
}
