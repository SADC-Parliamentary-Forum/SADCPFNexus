<?php

namespace App\Http\Controllers\Api\V1\Language;

use App\Http\Controllers\Controller;
use App\Models\Language\LanguageRoleAssignment;
use App\Models\Language\LanguageServicePolicy;
use App\Models\User;
use App\Modules\Language\Services\LanguageSettingsService;
use App\Modules\Language\Support\LanguageAuthority;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Editable Translation Services settings (Translation PRD §2, PRC-03, §15):
 * effective-dated policy versions and the named-reviewer register. Writes
 * need language.settings.manage and follow a two-person rule in the service.
 */
class LanguageSettingsController extends Controller
{
    public function __construct(
        private readonly LanguageSettingsService $settings,
        private readonly LanguageAuthority $authority,
    ) {}

    public function current(Request $request): JsonResponse
    {
        $this->authorizeView($request);
        $current = $this->settings->current((int) $request->user()->tenant_id);

        return response()->json(['data' => [
            'policy' => $current['policy'] ? $this->presentPolicy($current['policy']) : null,
            'source' => $current['policy'] ? 'policy' : 'defaults',
            'settings' => $current['settings'],
            'procurement_profile' => $current['procurement_profile'],
            'defaults' => LanguageSettingsService::DEFAULTS,
        ]]);
    }

    public function policies(Request $request): JsonResponse
    {
        $this->authorizeView($request);

        return response()->json([
            'data' => $this->settings->versions((int) $request->user()->tenant_id)
                ->map(fn (LanguageServicePolicy $p) => $this->presentPolicy($p))->all(),
        ]);
    }

    public function storePolicy(Request $request): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.settings.manage');
        $policy = $this->settings->createDraft($request->user(), $request->only(['effective_from', 'settings', 'policy_reference', 'notes']));

        return response()->json(['message' => 'Draft policy version saved. A second person must approve it.', 'data' => $this->presentPolicy($policy)], 201);
    }

    public function updatePolicy(Request $request, int $policy): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.settings.manage');
        $record = $this->settings->updateDraft($request->user(), $this->findPolicy($request, $policy),
            $request->only(['effective_from', 'settings', 'policy_reference', 'notes']));

        return response()->json(['message' => 'Draft policy version updated.', 'data' => $this->presentPolicy($record)]);
    }

    public function approvePolicy(Request $request, int $policy): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.settings.manage');
        $record = $this->settings->approve($request->user(), $this->findPolicy($request, $policy));

        return response()->json(['message' => 'Policy version approved.', 'data' => $this->presentPolicy($record)]);
    }

    public function discardPolicy(Request $request, int $policy): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.settings.manage');
        $record = $this->settings->discard($request->user(), $this->findPolicy($request, $policy));

        return response()->json(['message' => 'Draft policy version discarded.', 'data' => $this->presentPolicy($record)]);
    }

    public function assignments(Request $request): JsonResponse
    {
        $this->authorizeView($request);
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'active', 'rejected', 'revoked'])],
            'role' => ['sometimes', Rule::in(LanguageRoleAssignment::ROLES)],
            'language' => ['sometimes', Rule::in(config('language_services.languages'))],
        ]);

        $items = LanguageRoleAssignment::with('user:id,name,email')
            ->where('tenant_id', $request->user()->tenant_id)
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['role'] ?? null, fn ($q, $v) => $q->where('role', $v))
            ->when($filters['language'] ?? null, fn ($q, $v) => $q->where('language', $v))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
            ->orderBy('role')->orderBy('language')->orderByDesc('id')
            ->get();

        return response()->json(['data' => $items->map(fn (LanguageRoleAssignment $a) => $this->presentAssignment($a))->all()]);
    }

    public function storeAssignment(Request $request): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.settings.manage');
        $assignment = $this->settings->assign($request->user(),
            $request->only(['user_id', 'role', 'language', 'starts_on', 'ends_on', 'reason', 'policy_reference']));

        return response()->json([
            'message' => 'Designation proposed. A second person must confirm it before it takes effect.',
            'data' => $this->presentAssignment($assignment->load('user:id,name,email')),
        ], 201);
    }

    public function decideAssignment(Request $request, int $assignment): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.settings.manage');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['confirm', 'reject'])],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
        ]);
        $record = $this->settings->decideAssignment($request->user(), $this->findAssignment($request, $assignment),
            $data['decision'], $data['reason'] ?? null);

        return response()->json([
            'message' => $record->status === LanguageRoleAssignment::STATUS_ACTIVE ? 'Designation confirmed.' : 'Designation rejected.',
            'data' => $this->presentAssignment($record->load('user:id,name,email')),
        ]);
    }

    public function revokeAssignment(Request $request, int $assignment): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.settings.manage');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);
        $record = $this->settings->revoke($request->user(), $this->findAssignment($request, $assignment), $data['reason']);

        return response()->json(['message' => 'Designation revoked.', 'data' => $this->presentAssignment($record->load('user:id,name,email'))]);
    }

    /** People in the tenant who could be designated, for the register's picker. */
    public function candidates(Request $request): JsonResponse
    {
        $this->authority->authorize($request->user(), 'language.settings.manage');
        $data = $request->validate(['search' => ['required', 'string', 'min:2', 'max:100']]);
        $term = '%'.addcslashes(mb_strtolower($data['search']), '%_\\').'%';
        $excludedRoles = array_merge(config('access_control.auditor_roles', []), config('access_control.ict_platform_admin_roles', []));

        $users = User::where('tenant_id', $request->user()->tenant_id)
            ->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(email) LIKE ?', [$term]))
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', $excludedRoles))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'email']);

        return response()->json(['data' => $users]);
    }

    private function authorizeView(Request $request): void
    {
        $this->authority->authorize($request->user(), 'language.settings.view', 'language.settings.manage');
    }

    private function findPolicy(Request $request, int $id): LanguageServicePolicy
    {
        return LanguageServicePolicy::where('tenant_id', $request->user()->tenant_id)->findOrFail($id);
    }

    private function findAssignment(Request $request, int $id): LanguageRoleAssignment
    {
        return LanguageRoleAssignment::where('tenant_id', $request->user()->tenant_id)->findOrFail($id);
    }

    private function presentPolicy(LanguageServicePolicy $p): array
    {
        return [
            'id' => $p->id,
            'version' => $p->version,
            'status' => $p->status,
            'effective_from' => $p->effective_from?->toDateString(),
            'settings' => $p->settings,
            'policy_reference' => $p->policy_reference,
            'notes' => $p->notes,
            'created_by' => $p->created_by,
            'updated_by' => $p->updated_by,
            'approved_by' => $p->approved_by,
            'approved_at' => $p->approved_at?->toIso8601String(),
            'discarded_at' => $p->discarded_at?->toIso8601String(),
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    private function presentAssignment(LanguageRoleAssignment $a): array
    {
        return [
            'id' => $a->id,
            'user' => $a->user?->only(['id', 'name', 'email']),
            'role' => $a->role,
            'language' => $a->language,
            'starts_on' => $a->starts_on?->toDateString(),
            'ends_on' => $a->ends_on?->toDateString(),
            'reason' => $a->reason,
            'policy_reference' => $a->policy_reference,
            'status' => $a->status,
            'in_force' => $a->status === LanguageRoleAssignment::STATUS_ACTIVE
                && $a->starts_on->lte(today()) && ($a->ends_on === null || $a->ends_on->gte(today())),
            'assigned_by' => $a->assigned_by,
            'decided_by' => $a->decided_by,
            'decided_at' => $a->decided_at?->toIso8601String(),
            'decision_reason' => $a->decision_reason,
            'revoked_by' => $a->revoked_by,
            'revoked_at' => $a->revoked_at?->toIso8601String(),
            'revoke_reason' => $a->revoke_reason,
        ];
    }
}
