<?php

namespace App\Http\Controllers\Api\V1\Language;

use App\Http\Controllers\Controller;
use App\Models\Language\TermRelease;
use App\Modules\Language\Services\TermReleaseService;
use App\Modules\Language\Support\LanguageAuthority;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Immutable terminology releases, rollback-as-new-release and export (Translation PRD §10–§11). */
class TermReleaseController extends Controller
{
    public function __construct(
        private readonly TermReleaseService $releases,
        private readonly LanguageAuthority $authority,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.view', 'language.term.view_working');

        $releases = TermRelease::where('tenant_id', $request->user()->tenant_id)
            ->orderByDesc('release_number')
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json([
            'data' => collect($releases->items())->map(fn (TermRelease $r) => $this->present($r))->all(),
            'meta' => ['total' => $releases->total(), 'current_page' => $releases->currentPage(), 'last_page' => $releases->lastPage()],
        ]);
    }

    public function show(Request $request, int $release): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.view', 'language.term.view_working');

        return response()->json(['data' => $this->present($this->find($request, $release))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'rollback_to_release_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $release = $this->releases->publish(
            $request->user(), $data['label'], $data['notes'] ?? null, $data['rollback_to_release_id'] ?? null,
        );

        return response()->json([
            'message' => $release->rollback_of_release_id ? 'Rollback published as a new release.' : 'Release published.',
            'data' => $this->present($release),
        ], 201);
    }

    public function export(Request $request, int $release): StreamedResponse
    {
        $this->authority->authorize($request->user(), 'language.term.export');
        $format = $request->validate(['format' => ['sometimes', Rule::in(['csv', 'xlsx'])]])['format'] ?? 'csv';
        $record = $this->find($request, $release);

        return $this->releases->export($record, $format, $this->authority->allows($request->user(), 'language.term.view_working'));
    }

    private function find(Request $request, int $id): TermRelease
    {
        return TermRelease::where('tenant_id', $request->user()->tenant_id)->findOrFail($id);
    }

    private function present(TermRelease $r): array
    {
        return [
            'id' => $r->id, 'release_number' => $r->release_number, 'label' => $r->label, 'notes' => $r->notes,
            'manifest_hash' => $r->manifest_hash, 'entry_count' => $r->entry_count,
            'rollback_of_release_id' => $r->rollback_of_release_id, 'published_by' => $r->published_by,
            'published_at' => $r->published_at->toIso8601String(),
        ];
    }
}
