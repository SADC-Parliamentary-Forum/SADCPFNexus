<?php

namespace App\Http\Controllers\Api\V1\Language;

use App\Http\Controllers\Controller;
use App\Models\Language\TermConcept;
use App\Models\Language\TermDomain;
use App\Models\Language\TermRelease;
use App\Models\Language\TermReleaseEntry;
use App\Models\Language\TermVariant;
use App\Modules\Language\Services\TermReviewService;
use App\Modules\Language\Support\LanguageAuthority;
use App\Modules\Language\Support\TermText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Master Translation Register: approved-only search by default, the working
 * register for authorised staff, proposals and language review decisions
 * (Translation PRD §10, §14 GET /language/terms, POST /language/term-proposals).
 */
class TermController extends Controller
{
    public function __construct(
        private readonly TermReviewService $reviews,
        private readonly LanguageAuthority $authority,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['sometimes', Rule::in(['approved', 'working'])],
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'language' => ['sometimes', 'nullable', Rule::in(config('language_services.languages'))],
            'domain' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => ['sometimes', 'nullable', Rule::in(['draft', 'submitted', 'approved', 'rejected', 'superseded', 'withdrawn'])],
            'release' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return ($data['scope'] ?? 'approved') === 'working'
            ? $this->working($request, $data)
            : $this->approved($request, $data);
    }

    /** MTR-09: only published, approved values — drafts are never presented as the institutional standard. */
    private function approved(Request $request, array $data): JsonResponse
    {
        $user = $request->user();
        $this->authority->authorize($user, 'language.term.view', 'language.term.view_working');
        $showEvidence = $this->authority->allows($user, 'language.term.view_working');

        $release = TermRelease::where('tenant_id', $user->tenant_id)
            ->when($data['release'] ?? null, fn ($q, $n) => $q->where('release_number', $n), fn ($q) => $q->orderByDesc('release_number'))
            ->first();

        if ($release === null) {
            return response()->json(['data' => [], 'meta' => ['scope' => 'approved', 'release_number' => null, 'total' => 0]]);
        }

        $page = TermReleaseEntry::where('release_id', $release->id)
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where('normalized_form', 'like', '%'.$this->likeEscape(TermText::fold($term)).'%'))
            ->when($data['language'] ?? null, fn ($q, $lang) => $q->where('language', $lang))
            ->when($data['domain'] ?? null, fn ($q, $domain) => $q->where('domain', $domain))
            ->orderBy('external_id')->orderBy('language')->orderBy('id')
            ->paginate($data['per_page'] ?? 50);

        return response()->json([
            'data' => collect($page->items())->map(fn (TermReleaseEntry $e) => [
                'external_id' => $e->external_id, 'concept_id' => $e->concept_id, 'domain' => $e->domain,
                'language' => $e->language, 'variant_type' => $e->variant_type, 'form' => $e->form,
                'status' => 'approved', 'revision' => $e->revision, 'effective_date' => $e->effective_date?->toDateString(),
                'usage_note' => $e->usage_note, 'evidence' => $showEvidence ? $e->evidence : null,
            ])->all(),
            'meta' => [
                'scope' => 'approved', 'release_number' => $release->release_number, 'release_id' => $release->id,
                'published_at' => $release->published_at->toIso8601String(),
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
            ],
        ]);
    }

    private function working(Request $request, array $data): JsonResponse
    {
        $user = $request->user();
        $this->authority->authorize($user, 'language.term.view_working');

        $page = TermVariant::query()
            ->with(['concept:id,external_id,domain_id,usage_note', 'concept.domain:id,name'])
            ->where('tenant_id', $user->tenant_id)
            ->when($data['status'] ?? null,
                fn ($q, $status) => $q->where('status', $status),
                fn ($q) => $q->whereNotIn('status', [TermVariant::STATUS_SUPERSEDED, TermVariant::STATUS_WITHDRAWN]))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where('normalized_form', 'like', '%'.$this->likeEscape(TermText::fold($term)).'%'))
            ->when($data['language'] ?? null, fn ($q, $lang) => $q->where('language', $lang))
            ->when($data['domain'] ?? null, fn ($q, $domain) => $q->whereHas('concept.domain', fn ($d) => $d->where('name', $domain)))
            ->orderBy('concept_id')->orderBy('language')->orderByDesc('revision')
            ->paginate($data['per_page'] ?? 50);

        return response()->json([
            'data' => collect($page->items())->map(fn (TermVariant $v) => $this->presentVariant($v))->all(),
            'meta' => ['scope' => 'working', 'total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function domains(Request $request): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.view', 'language.term.view_working');

        return response()->json(['data' => TermDomain::where('tenant_id', $request->user()->tenant_id)
            ->where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    public function concept(Request $request, int $concept): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.view_working');
        $record = TermConcept::where('tenant_id', $request->user()->tenant_id)->with('domain:id,name')->findOrFail($concept);

        return response()->json(['data' => [
            'id' => $record->id, 'external_id' => $record->external_id, 'domain' => $record->domain->name,
            'definition' => $record->definition, 'usage_note' => $record->usage_note,
            'source_reference' => $record->source_reference, 'source_revision' => $record->source_revision,
            'variants' => $record->variants()->with('concept.domain')->orderBy('language')->orderByDesc('revision')->get()
                ->map(fn (TermVariant $v) => $this->presentVariant($v))->all(),
        ]]);
    }

    /** MTR-04: a suggestion enters the review queue; it never edits the published register. */
    public function propose(Request $request): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.term.propose');
        $data = $request->validate([
            'concept_id' => ['required', 'integer'],
            'language' => ['required', Rule::in(config('language_services.languages'))],
            'form' => ['required', 'string', 'max:500'],
            'variant_type' => ['sometimes', Rule::in(TermVariant::TYPES)],
            'reason' => ['required', 'string', 'max:2000'],
            'cited_passage' => ['required', 'string', 'max:2000'],
            'evidence' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'grammar_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $concept = TermConcept::where('tenant_id', $request->user()->tenant_id)->findOrFail($data['concept_id']);

        $variant = $this->reviews->propose($request->user(), $concept, $data);

        return response()->json(['message' => 'Suggestion sent for language review.', 'data' => $this->presentVariant($variant->load('concept.domain'))], 201);
    }

    public function submit(Request $request, int $variant): JsonResponse
    {
        $user = $request->user();
        $record = $this->tenantVariant($request, $variant);
        // The coordinator queues any draft; a proposer only their own.
        abort_unless($this->authority->allows($user, 'language.term.manage')
            || ((int) $record->created_by === (int) $user->id && $this->authority->allows($user, 'language.term.propose')), 403);

        return response()->json(['message' => 'Sent for language review.', 'data' => $this->presentVariant($this->reviews->submit($request->user(), $record)->load('concept.domain'))]);
    }

    public function decide(Request $request, int $variant): JsonResponse
    {
        // Coarse check before lookup; the service enforces the value's own language authority.
        $this->authority->authorize($request->user(), ...$this->reviewPermissions());
        $record = $this->tenantVariant($request, $variant);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'revision' => ['required', 'integer', 'min:1'],
            'evidence' => ['required_if:decision,approve', 'nullable', 'string', 'max:5000'],
            'effective_date' => ['required_if:decision,approve', 'nullable', 'date'],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
        ]);

        $record = $this->reviews->decide($request->user(), $record, $data);

        return response()->json([
            'message' => $record->status === TermVariant::STATUS_APPROVED ? 'Value approved.' : 'Value rejected.',
            'data' => $this->presentVariant($record->load('concept.domain')),
        ]);
    }

    public function reviewQueue(Request $request): JsonResponse
    {
        $data = $request->validate(['language' => ['required', Rule::in(config('language_services.languages'))]]);
        $user = $request->user();
        $this->authority->authorize($user, "language.term.review.{$data['language']}", 'language.term.manage');

        $items = TermVariant::with('concept.domain')
            ->where('tenant_id', $user->tenant_id)->where('language', $data['language'])
            ->whereIn('status', TermVariant::PENDING_STATUSES)
            ->orderByRaw("CASE WHEN status = 'submitted' THEN 0 ELSE 1 END")->orderBy('id')
            ->paginate(min((int) $request->integer('per_page', 50), 100));

        return response()->json([
            'data' => collect($items->items())->map(fn (TermVariant $v) => $this->presentVariant($v) + [
                'can_review' => (int) $v->created_by !== (int) $user->id,
            ])->all(),
            'meta' => ['total' => $items->total(), 'current_page' => $items->currentPage(), 'last_page' => $items->lastPage()],
        ]);
    }

    /** @return list<string> */
    private function reviewPermissions(): array
    {
        return array_map(fn (string $lang) => "language.term.review.{$lang}", config('language_services.languages'));
    }

    private function tenantVariant(Request $request, int $id): TermVariant
    {
        return TermVariant::where('tenant_id', $request->user()->tenant_id)->findOrFail($id);
    }

    private function presentVariant(TermVariant $v): array
    {
        return [
            'id' => $v->id, 'concept_id' => $v->concept_id, 'external_id' => $v->concept?->external_id,
            'domain' => $v->concept?->domain?->name, 'language' => $v->language, 'variant_type' => $v->variant_type,
            'form' => $v->form, 'status' => $v->status, 'revision' => $v->revision, 'evidence' => $v->evidence,
            'grammar_note' => $v->grammar_note, 'proposal_reason' => $v->proposal_reason, 'cited_passage' => $v->cited_passage,
            'conflicts_with_variant_id' => $v->conflicts_with_variant_id, 'supersedes_variant_id' => $v->supersedes_variant_id,
            'legacy_status' => $v->legacy_status, 'legacy_approved_by' => $v->legacy_approved_by,
            'created_by' => $v->created_by, 'reviewed_by' => $v->reviewed_by,
            'reviewed_at' => $v->reviewed_at?->toIso8601String(), 'review_reason' => $v->review_reason,
            'effective_date' => $v->effective_date?->toDateString(),
        ];
    }

    private function likeEscape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
