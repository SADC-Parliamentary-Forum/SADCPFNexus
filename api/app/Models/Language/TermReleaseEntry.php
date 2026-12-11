<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** One approved value as it stood in a release; denormalised so the snapshot never drifts. */
class TermReleaseEntry extends Model
{
    public $timestamps = false;

    protected $table = 'language_term_release_entries';

    protected $fillable = [
        'tenant_id', 'release_id', 'variant_id', 'concept_id', 'external_id', 'domain', 'language',
        'variant_type', 'form', 'normalized_form', 'usage_note', 'evidence', 'revision', 'effective_date',
    ];

    protected $casts = ['revision' => 'integer', 'effective_date' => 'date:Y-m-d'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Terminology releases are immutable.'));
        static::deleting(fn () => throw new LogicException('Terminology releases are immutable.'));
    }
}
