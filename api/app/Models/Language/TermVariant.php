<?php

namespace App\Models\Language;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One language value of a concept (MTR-02). Approval is per value, never per
 * concept row. A value's text is append-only: a change is a new revision that
 * supersedes the old one, so history and release snapshots stay intact.
 */
class TermVariant extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_SUPERSEDED = 'superseded';

    public const STATUS_WITHDRAWN = 'withdrawn';

    /** Values still awaiting a language decision. */
    public const PENDING_STATUSES = [self::STATUS_DRAFT, self::STATUS_SUBMITTED];

    public const TYPES = ['preferred', 'alternative', 'abbreviation', 'deprecated', 'forbidden'];

    protected $table = 'language_term_variants';

    protected $fillable = [
        'tenant_id', 'concept_id', 'language', 'variant_type', 'form', 'normalized_form',
        'grammar_note', 'evidence', 'status', 'revision', 'supersedes_variant_id',
        'conflicts_with_variant_id', 'proposal_reason', 'cited_passage', 'created_by',
        'reviewed_by', 'reviewed_at', 'review_reason', 'effective_date',
        'legacy_status', 'legacy_approved_by', 'import_id',
    ];

    protected $casts = [
        'revision' => 'integer',
        'reviewed_at' => 'datetime',
        'effective_date' => 'date:Y-m-d',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $variant): void {
            if ($variant->isDirty(['form', 'normalized_form', 'language', 'concept_id', 'tenant_id', 'variant_type', 'created_by'])) {
                throw new LogicException('A terminology value is append-only; create a new revision instead.');
            }
        });
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(TermConcept::class, 'concept_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
