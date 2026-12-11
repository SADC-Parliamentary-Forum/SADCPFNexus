<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One version of the tenant's Translation Services policy (PRD §2, PRC-03).
 * Drafts are edited freely; once approved by a second person a version is
 * immutable, and a later version with a later effective date replaces it.
 */
class LanguageServicePolicy extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DISCARDED = 'discarded';

    protected $table = 'language_service_policies';

    protected $fillable = [
        'tenant_id', 'version', 'status', 'effective_from', 'settings', 'policy_reference', 'notes',
        'created_by', 'updated_by', 'approved_by', 'approved_at', 'discarded_by', 'discarded_at',
    ];

    protected $casts = [
        'settings' => 'array',
        'effective_from' => 'date',
        'approved_at' => 'datetime',
        'discarded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $policy): void {
            if ($policy->getOriginal('status') !== self::STATUS_DRAFT) {
                throw new LogicException('Only draft policy versions can be changed.');
            }
        });
        static::deleting(function (): void {
            throw new LogicException('Policy versions are kept for audit; discard a draft instead.');
        });
    }
}
