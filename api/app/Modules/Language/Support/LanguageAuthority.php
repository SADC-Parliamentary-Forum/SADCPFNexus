<?php

namespace App\Modules\Language\Support;

use App\Models\Language\LanguageRoleAssignment;
use App\Models\User;
use App\Modules\AccessControl\Services\PolicyDecisionPoint;

/**
 * Permission checks for the Master Translation Register, routed through the
 * central Policy Decision Point (denials, SoD, ICT/auditor blocks).
 *
 * Language authority (approving a language value, publishing a release) comes
 * from the named-reviewer register (language_role_assignments): the person
 * must hold an active, second-person-confirmed designation in force today,
 * and the PDP must still allow the matching permission. A permission granted
 * any other way, or inherited from a system administrator role, confers no
 * authority (Translation PRD §2). Auditors and ICT platform administrators are
 * refused outright.
 */
class LanguageAuthority
{
    /** Read-only actions; every other language.* permission changes the register. */
    private const READ_PERMISSIONS = ['language.term.view', 'language.term.view_working', 'language.term.export', 'language.settings.view'];

    public function __construct(private readonly PolicyDecisionPoint $pdp) {}

    public function allows(User $user, string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            // Auditors read evidence; they never change the register (PRD §2).
            if (! in_array($permission, self::READ_PERMISSIONS, true) && $this->isAuditor($user)) {
                continue;
            }
            if ($this->pdp->authorize($user, $permission)->allowed) {
                return true;
            }
        }

        return false;
    }

    public function authorize(User $user, string ...$permissions): void
    {
        abort_unless($this->allows($user, ...$permissions), 403, 'You do not have permission for this terminology action.');
    }

    public function holdsAuthority(User $user, string $permission): bool
    {
        if ($this->isAuditor($user) || $user->hasAnyRole(config('access_control.ict_platform_admin_roles', []))) {
            return false;
        }
        if (! $this->pdp->authorize($user, $permission)->allowed) {
            return false;
        }

        $designation = LanguageRoleAssignment::inForce()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id);
        if (str_starts_with($permission, 'language.term.review.')) {
            $designation->where('role', LanguageRoleAssignment::ROLE_REVIEWER)
                ->where('language', substr($permission, strlen('language.term.review.')));
        } elseif ($permission === 'language.term.publish_release') {
            $designation->where('role', LanguageRoleAssignment::ROLE_RELEASE_AUTHORITY);
        } else {
            return false;
        }

        return $designation->exists();
    }

    public function authorizeAuthority(User $user, string $permission): void
    {
        abort_unless($this->holdsAuthority($user, $permission), 403, 'You do not hold this language authority.');
    }

    private function isAuditor(User $user): bool
    {
        return $user->hasAnyRole(config('access_control.auditor_roles', []));
    }
}
