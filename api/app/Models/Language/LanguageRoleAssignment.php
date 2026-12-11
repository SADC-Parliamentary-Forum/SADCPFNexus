<?php

namespace App\Models\Language;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A named designation in the language-authority register (PRD §2, §10
 * MTR-05): a reviewer for one language, or a terminology release authority.
 * It confers authority only while active, confirmed by a second person and
 * within its dates.
 */
class LanguageRoleAssignment extends Model
{
    public const ROLE_REVIEWER = 'reviewer';

    public const ROLE_RELEASE_AUTHORITY = 'release_authority';

    public const ROLES = [self::ROLE_REVIEWER, self::ROLE_RELEASE_AUTHORITY];

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_REVOKED = 'revoked';

    protected $table = 'language_role_assignments';

    protected $fillable = [
        'tenant_id', 'user_id', 'role', 'language', 'starts_on', 'ends_on', 'reason', 'policy_reference',
        'status', 'assigned_by', 'decided_by', 'decided_at', 'decision_reason',
        'revoked_by', 'revoked_at', 'revoke_reason',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'decided_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $assignment): void {
            foreach (['tenant_id', 'user_id', 'role', 'language', 'starts_on', 'reason', 'assigned_by'] as $field) {
                if ($assignment->isDirty($field)) {
                    throw new LogicException("Assignment {$field} cannot change; revoke and assign again.");
                }
            }
            $from = $assignment->getOriginal('status');
            $allowed = [
                self::STATUS_PENDING => [self::STATUS_PENDING, self::STATUS_ACTIVE, self::STATUS_REJECTED, self::STATUS_REVOKED],
                self::STATUS_ACTIVE => [self::STATUS_ACTIVE, self::STATUS_REVOKED],
            ];
            if (! in_array($assignment->status, $allowed[$from] ?? [$from], true)) {
                throw new LogicException("A {$from} designation cannot become {$assignment->status}.");
            }
        });
        static::deleting(function (): void {
            throw new LogicException('Assignments are kept for audit; revoke instead.');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Active, confirmed and within its dates today. */
    public function scopeInForce(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->where('status', self::STATUS_ACTIVE)
            ->whereDate('starts_on', '<=', $today)
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }
}
