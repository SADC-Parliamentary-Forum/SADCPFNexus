<?php

namespace App\Modules\Language\Services;

use App\Models\AuditLog;
use App\Models\Language\LanguageRoleAssignment;
use App\Models\Language\LanguageServicePolicy;
use App\Models\ProcurementPolicyProfile;
use App\Models\User;
use App\Modules\Language\Support\LanguageRegisterLock;
use App\Modules\Language\Support\LanguageRuleViolation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Editable Translation Services settings (PRD §2, §5 PRC-03, §15): workshop
 * decisions live in versioned, effective-dated policy rows and the
 * named-reviewer register instead of config files.
 *
 * Both follow a two-person rule: whoever drafts a policy version or proposes
 * a designation cannot approve or confirm it, and nobody can designate
 * themselves. Procurement thresholds are not copied here; the policy points
 * at an existing procurement policy profile, the single source of bands.
 */
class LanguageSettingsService
{
    /** Values used until a tenant approves its first policy version. */
    public const DEFAULTS = [
        'workshop_status' => 'provisional',
        'procurement_policy_profile_id' => null,
        'internal_capacity_word_limit' => null,
        'approval_workflows' => ['request' => null, 'external_procurement' => null, 'invoice' => null],
        'invoice_variance_tolerance_percent' => 0,
        'independent_qa_required' => true,
        'default_turnaround_working_days' => 10,
        'require_import_rehearsal' => true,
        'supplier_mfa_required' => true,
    ];

    // ── Policy versions ──────────────────────────────────────────────────

    /** @return array{policy: ?LanguageServicePolicy, settings: array<string, mixed>, procurement_profile: ?array<string, mixed>} */
    public function current(int $tenantId, ?Carbon $asOf = null): array
    {
        $policy = LanguageServicePolicy::where('tenant_id', $tenantId)
            ->where('status', LanguageServicePolicy::STATUS_APPROVED)
            ->whereDate('effective_from', '<=', ($asOf ?? now())->toDateString())
            ->orderByDesc('effective_from')->orderByDesc('version')
            ->first();

        $settings = array_replace_recursive(self::DEFAULTS, $policy?->settings ?? []);
        $profile = $settings['procurement_policy_profile_id']
            ? ProcurementPolicyProfile::where('tenant_id', $tenantId)->find($settings['procurement_policy_profile_id'])
            : null;

        return [
            'policy' => $policy,
            'settings' => $settings,
            'procurement_profile' => $profile?->only([
                'id', 'key', 'name', 'direct_purchase_limit', 'quotation_limit', 'tender_threshold', 'minimum_quotes_required',
            ]),
        ];
    }

    public function setting(int $tenantId, string $key): mixed
    {
        return Arr::get($this->current($tenantId)['settings'], $key);
    }

    public function versions(int $tenantId): Collection
    {
        return LanguageServicePolicy::where('tenant_id', $tenantId)->orderByDesc('version')->get();
    }

    public function createDraft(User $actor, array $data): LanguageServicePolicy
    {
        $data = $this->validatePolicy((int) $actor->tenant_id, $data);

        return DB::transaction(function () use ($actor, $data): LanguageServicePolicy {
            LanguageRegisterLock::acquire((int) $actor->tenant_id);
            $version = (int) LanguageServicePolicy::where('tenant_id', $actor->tenant_id)->max('version') + 1;

            $policy = LanguageServicePolicy::create($data + [
                'tenant_id' => $actor->tenant_id,
                'version' => $version,
                'status' => LanguageServicePolicy::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);

            $this->audit('language.policy.drafted', $policy, null, $policy->only(['version', 'effective_from', 'settings']));

            return $policy;
        });
    }

    public function updateDraft(User $actor, LanguageServicePolicy $policy, array $data): LanguageServicePolicy
    {
        $data = $this->validatePolicy((int) $policy->tenant_id, $data);

        return DB::transaction(function () use ($actor, $policy, $data): LanguageServicePolicy {
            $policy = $this->lockedDraft($policy);
            $old = $policy->only(['effective_from', 'settings', 'policy_reference', 'notes', 'updated_by']);

            // The last editor counts as an author for the two-person rule.
            $policy->update($data + ['updated_by' => $actor->id]);
            $this->audit('language.policy.draft_updated', $policy, $old, $policy->only(array_keys($old)));

            return $policy;
        });
    }

    public function approve(User $actor, LanguageServicePolicy $policy): LanguageServicePolicy
    {
        return DB::transaction(function () use ($actor, $policy): LanguageServicePolicy {
            $policy = $this->lockedDraft($policy);

            if (in_array((int) $actor->id, [(int) $policy->created_by, (int) $policy->updated_by], true)) {
                throw new LanguageRuleViolation('four_eyes_required',
                    'A policy version must be approved by someone who neither drafted nor last edited it.', 403);
            }
            if ($policy->effective_from->lt(now()->startOfDay())) {
                throw new LanguageRuleViolation('retroactive_policy',
                    'The effective date is in the past. Set today or a later date before approving.', 422);
            }
            // References (profile, workflows) may have been removed since the draft was saved.
            $this->validatePolicy((int) $policy->tenant_id, $policy->only(['effective_from', 'settings', 'policy_reference', 'notes']));

            $policy->update([
                'status' => LanguageServicePolicy::STATUS_APPROVED,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);
            $this->audit('language.policy.approved', $policy, ['status' => 'draft'], ['status' => 'approved', 'version' => $policy->version]);

            return $policy;
        });
    }

    public function discard(User $actor, LanguageServicePolicy $policy): LanguageServicePolicy
    {
        return DB::transaction(function () use ($actor, $policy): LanguageServicePolicy {
            $policy = $this->lockedDraft($policy);
            $policy->update([
                'status' => LanguageServicePolicy::STATUS_DISCARDED,
                'discarded_by' => $actor->id,
                'discarded_at' => now(),
            ]);
            $this->audit('language.policy.discarded', $policy, ['status' => 'draft'], ['status' => 'discarded']);

            return $policy;
        });
    }

    // ── Named-reviewer register ──────────────────────────────────────────

    public function assign(User $actor, array $data): LanguageRoleAssignment
    {
        $tenantId = (int) $actor->tenant_id;
        $data = Validator::make($data, [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenantId)],
            'role' => ['required', Rule::in(LanguageRoleAssignment::ROLES)],
            'language' => ['nullable', 'required_if:role,'.LanguageRoleAssignment::ROLE_REVIEWER,
                'prohibited_unless:role,'.LanguageRoleAssignment::ROLE_REVIEWER, Rule::in(config('language_services.languages'))],
            'starts_on' => ['required', 'date', 'after_or_equal:today'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'policy_reference' => ['nullable', 'string', 'max:255'],
        ])->validate();

        if ((int) $data['user_id'] === (int) $actor->id) {
            throw new LanguageRuleViolation('self_assignment', 'You cannot designate yourself.', 403);
        }
        $this->assertEligible(User::findOrFail($data['user_id']));

        return DB::transaction(function () use ($actor, $data, $tenantId): LanguageRoleAssignment {
            LanguageRegisterLock::acquire($tenantId);
            $slot = LanguageRoleAssignment::where('tenant_id', $tenantId)->where('user_id', $data['user_id'])
                ->where('role', $data['role'])->where('language', $data['language'] ?? null);

            // A designation past its end date no longer counts as open: close it so it can be renewed.
            foreach ((clone $slot)->where('status', LanguageRoleAssignment::STATUS_ACTIVE)
                ->whereDate('ends_on', '<', today())->lockForUpdate()->get() as $lapsed) {
                $this->close($lapsed, $actor, 'Lapsed: end date passed.');
            }

            $open = (clone $slot)
                ->whereIn('status', [LanguageRoleAssignment::STATUS_PENDING, LanguageRoleAssignment::STATUS_ACTIVE])
                ->exists();
            if ($open) {
                throw new LanguageRuleViolation('duplicate_assignment',
                    'This person already has an open designation for this role.', 409);
            }

            $assignment = LanguageRoleAssignment::create($data + [
                'tenant_id' => $tenantId,
                'language' => $data['language'] ?? null,
                'status' => LanguageRoleAssignment::STATUS_PENDING,
                'assigned_by' => $actor->id,
            ]);
            $this->audit('language.assignment.proposed', $assignment, null,
                $assignment->only(['user_id', 'role', 'language', 'starts_on', 'ends_on', 'reason']));

            return $assignment;
        });
    }

    public function decideAssignment(User $actor, LanguageRoleAssignment $assignment, string $decision, ?string $reason): LanguageRoleAssignment
    {
        return DB::transaction(function () use ($actor, $assignment, $decision, $reason): LanguageRoleAssignment {
            $assignment = $this->lockedAssignment($assignment);

            if ($assignment->status !== LanguageRoleAssignment::STATUS_PENDING) {
                throw new LanguageRuleViolation('not_pending', 'This designation has already been decided.', 409);
            }
            if (in_array((int) $actor->id, [(int) $assignment->assigned_by, (int) $assignment->user_id], true)) {
                throw new LanguageRuleViolation('four_eyes_required',
                    'A designation must be confirmed by someone other than its proposer or the designated person.', 403);
            }

            $confirmed = $decision === 'confirm';
            if ($confirmed) {
                // Circumstances may have changed since the proposal.
                $this->assertEligible($assignment->user);
                if ($assignment->ends_on !== null && $assignment->ends_on->lt(today())) {
                    throw new LanguageRuleViolation('designation_expired',
                        'This designation has already ended. Propose a new one.', 422);
                }
            }
            $assignment->update([
                'status' => $confirmed ? LanguageRoleAssignment::STATUS_ACTIVE : LanguageRoleAssignment::STATUS_REJECTED,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_reason' => $reason,
            ]);
            if ($confirmed) {
                // The register is the authority; the direct permission only opens the review endpoints.
                $assignment->user->givePermissionTo(self::permissionFor($assignment));
            }

            $this->audit($confirmed ? 'language.assignment.confirmed' : 'language.assignment.rejected', $assignment,
                ['status' => 'pending'], ['status' => $assignment->status, 'reason' => $reason]);

            return $assignment;
        });
    }

    public function revoke(User $actor, LanguageRoleAssignment $assignment, string $reason): LanguageRoleAssignment
    {
        return DB::transaction(function () use ($actor, $assignment, $reason): LanguageRoleAssignment {
            $assignment = $this->lockedAssignment($assignment);

            if (! in_array($assignment->status, [LanguageRoleAssignment::STATUS_PENDING, LanguageRoleAssignment::STATUS_ACTIVE], true)) {
                throw new LanguageRuleViolation('not_open', 'Only pending or active designations can be revoked.', 409);
            }

            return $this->close($assignment, $actor, $reason);
        });
    }

    /** Revoke an open designation and remove the permission its confirmation granted. */
    private function close(LanguageRoleAssignment $assignment, User $actor, string $reason): LanguageRoleAssignment
    {
        $previous = $assignment->status;
        $assignment->update([
            'status' => LanguageRoleAssignment::STATUS_REVOKED,
            'revoked_by' => $actor->id,
            'revoked_at' => now(),
            'revoke_reason' => $reason,
        ]);

        $permission = self::permissionFor($assignment);
        if ($previous === LanguageRoleAssignment::STATUS_ACTIVE && $assignment->user->hasDirectPermission($permission)) {
            $assignment->user->revokePermissionTo($permission);
        }

        $this->audit('language.assignment.revoked', $assignment, ['status' => $previous],
            ['status' => 'revoked', 'reason' => $reason]);

        return $assignment;
    }

    private function assertEligible(User $user): void
    {
        if ($user->hasAnyRole(array_merge(config('access_control.auditor_roles', []), config('access_control.ict_platform_admin_roles', [])))) {
            throw new LanguageRuleViolation('ineligible_user',
                'Auditors and ICT platform administrators cannot hold language authority.', 422);
        }
    }

    /** Re-read under the register lock, tenant-scoped, so status checks see committed state. */
    private function lockedDraft(LanguageServicePolicy $policy): LanguageServicePolicy
    {
        LanguageRegisterLock::acquire((int) $policy->tenant_id);
        $policy = LanguageServicePolicy::where('tenant_id', $policy->tenant_id)->whereKey($policy->id)->lockForUpdate()->firstOrFail();
        $this->assertDraft($policy);

        return $policy;
    }

    private function lockedAssignment(LanguageRoleAssignment $assignment): LanguageRoleAssignment
    {
        LanguageRegisterLock::acquire((int) $assignment->tenant_id);

        return LanguageRoleAssignment::where('tenant_id', $assignment->tenant_id)->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
    }

    public static function permissionFor(LanguageRoleAssignment $assignment): string
    {
        return $assignment->role === LanguageRoleAssignment::ROLE_REVIEWER
            ? "language.term.review.{$assignment->language}"
            : 'language.term.publish_release';
    }

    // ── Internals ────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function validatePolicy(int $tenantId, array $data): array
    {
        if (($data['effective_from'] ?? null) instanceof Carbon) {
            $data['effective_from'] = $data['effective_from']->toDateString();
        }
        $workflow = fn () => Rule::exists('approval_workflows', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at');

        $validated = Validator::make($data, [
            'effective_from' => ['required', 'date'],
            'policy_reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'settings' => ['required', 'array'],
            'settings.workshop_status' => ['required', Rule::in(['provisional', 'ratified'])],
            'settings.procurement_policy_profile_id' => ['nullable', 'integer',
                Rule::exists('procurement_policy_profiles', 'id')->where('tenant_id', $tenantId)],
            'settings.internal_capacity_word_limit' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'settings.approval_workflows' => ['nullable', 'array'],
            'settings.approval_workflows.request' => ['nullable', 'integer', $workflow()],
            'settings.approval_workflows.external_procurement' => ['nullable', 'integer', $workflow()],
            'settings.approval_workflows.invoice' => ['nullable', 'integer', $workflow()],
            'settings.invoice_variance_tolerance_percent' => ['required', 'numeric', 'min:0', 'max:25'],
            'settings.independent_qa_required' => ['required', 'boolean'],
            'settings.default_turnaround_working_days' => ['required', 'integer', 'min:1', 'max:120'],
            'settings.require_import_rehearsal' => ['required', 'boolean'],
            'settings.supplier_mfa_required' => ['required', 'boolean'],
        ])->validate();

        // Keep only known keys, typed, so a version stores exactly the schema above.
        $in = $validated['settings'];
        $workflows = Arr::only(is_array($in['approval_workflows'] ?? null) ? $in['approval_workflows'] : [],
            array_keys(self::DEFAULTS['approval_workflows']));
        $intOrNull = fn ($v) => $v === null || $v === '' ? null : (int) $v;

        $validated['settings'] = [
            'workshop_status' => (string) $in['workshop_status'],
            'procurement_policy_profile_id' => $intOrNull($in['procurement_policy_profile_id'] ?? null),
            'internal_capacity_word_limit' => $intOrNull($in['internal_capacity_word_limit'] ?? null),
            'approval_workflows' => array_map($intOrNull, $workflows + self::DEFAULTS['approval_workflows']),
            'invoice_variance_tolerance_percent' => (float) $in['invoice_variance_tolerance_percent'],
            'independent_qa_required' => (bool) $in['independent_qa_required'],
            'default_turnaround_working_days' => (int) $in['default_turnaround_working_days'],
            'require_import_rehearsal' => (bool) $in['require_import_rehearsal'],
            'supplier_mfa_required' => (bool) $in['supplier_mfa_required'],
        ];

        return $validated;
    }

    private function assertDraft(LanguageServicePolicy $policy): void
    {
        if ($policy->status !== LanguageServicePolicy::STATUS_DRAFT) {
            throw new LanguageRuleViolation('not_draft',
                'Approved or discarded versions cannot change. Create a new version instead.', 409);
        }
    }

    private function audit(string $event, LanguageServicePolicy|LanguageRoleAssignment $model, ?array $old, array $new): void
    {
        AuditLog::record($event, [
            'auditable_type' => $model::class, 'auditable_id' => $model->id,
            'old_values' => $old, 'new_values' => $new, 'tags' => ['language', 'settings'],
        ]);
    }
}
