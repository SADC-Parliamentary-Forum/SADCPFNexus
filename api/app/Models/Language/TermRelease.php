<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Immutable published snapshot of approved terminology (MTR-06). Rollback
 * issues a new release; nothing rewrites an existing one.
 */
class TermRelease extends Model
{
    protected $table = 'language_term_releases';

    protected $fillable = [
        'tenant_id', 'release_number', 'label', 'notes', 'manifest_hash', 'entry_count',
        'rollback_of_release_id', 'published_by', 'published_at',
    ];

    protected $casts = [
        'release_number' => 'integer',
        'entry_count' => 'integer',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Terminology releases are immutable.'));
        static::deleting(fn () => throw new LogicException('Terminology releases are immutable.'));
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TermReleaseEntry::class, 'release_id');
    }
}
