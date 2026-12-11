<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Model;

/** Controlled terminology domain taxonomy (Translation PRD §11 "domain"). */
class TermDomain extends Model
{
    protected $table = 'language_term_domains';

    protected $fillable = ['tenant_id', 'name', 'normalized_name', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean'];
}
