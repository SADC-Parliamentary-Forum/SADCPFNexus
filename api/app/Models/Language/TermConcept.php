<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * A terminology concept (MTR-01). The external ID is stable and immutable;
 * the same surface word may belong to several concepts.
 */
class TermConcept extends Model
{
    protected $table = 'language_term_concepts';

    protected $fillable = [
        'tenant_id', 'external_id', 'domain_id', 'definition', 'usage_note',
        'source_reference', 'source_revision', 'status', 'created_by', 'import_id',
    ];

    protected $casts = ['source_revision' => 'integer'];

    protected static function booted(): void
    {
        static::updating(function (self $concept): void {
            if ($concept->isDirty(['external_id', 'tenant_id'])) {
                throw new LogicException('A concept ID is immutable.');
            }
        });
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(TermDomain::class, 'domain_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(TermVariant::class, 'concept_id');
    }
}
