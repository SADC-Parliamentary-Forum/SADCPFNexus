<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Model;

/** A previewed (dry-run) or committed master-file import (IMP-01..IMP-03). */
class TermImport extends Model
{
    protected $table = 'language_term_imports';

    protected $fillable = [
        'tenant_id', 'original_filename', 'file_type', 'input_hash', 'status', 'rows', 'summary',
        'unknown_domains', 'plan_hash', 'result', 'created_by', 'committed_by', 'committed_at',
        'rehearsed_plan_hash', 'rehearsal_result', 'rehearsed_by', 'rehearsed_at',
    ];

    protected $casts = [
        'rows' => 'array',
        'summary' => 'array',
        'unknown_domains' => 'array',
        'result' => 'array',
        'committed_at' => 'datetime',
        'rehearsal_result' => 'array',
        'rehearsed_at' => 'datetime',
    ];
}
