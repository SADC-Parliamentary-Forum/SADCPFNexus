<?php

namespace App\Modules\Language\Support;

use Illuminate\Support\Facades\DB;

/**
 * Serialises writes to one tenant's Master Translation Register. Import
 * commits, proposals, review decisions and release publication all take this
 * transaction-scoped advisory lock first, so a commit's re-plan, a decision's
 * supersede step and a release snapshot never interleave. Must be called
 * inside a transaction; the lock is released at commit or rollback.
 */
final class LanguageRegisterLock
{
    /** Advisory-lock namespace for the register (arbitrary, unique to this module). */
    private const NAMESPACE = 735101;

    public static function acquire(int $tenantId): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [self::NAMESPACE, $tenantId]);
        }
    }
}
