<?php

use App\Modules\AccessControl\Services\CanonicalRoleManager;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

/**
 * Register Master Translation Register permissions (Translation PRD §10, §15).
 * No role template grants them yet: reviewer, coordinator and release roles
 * await the E0-02 policy and role workshop, so tenants grant them per user.
 * Idempotent by design.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $permissions = [
        'language.term.view', 'language.term.view_working', 'language.term.propose',
        'language.term.manage', 'language.term.import', 'language.term.export',
        'language.term.review.en', 'language.term.review.fr', 'language.term.review.pt',
        'language.term.publish_release',
    ];

    public function up(): void
    {
        foreach ($this->permissions as $name) {
            foreach (['sanctum', 'web'] as $guard) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => $guard]);
            }
        }

        app(CanonicalRoleManager::class)->synchronize();
    }

    public function down(): void
    {
        Permission::whereIn('name', $this->permissions)->delete();

        app(CanonicalRoleManager::class)->synchronize();
    }
};
