<?php

use App\Modules\AccessControl\Services\CanonicalRoleManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Editable, versioned settings for Translation Services (Translation PRD §2,
 * §5 PRC-03, §15) so workshop outcomes are captured as data, not config:
 *
 *  - language_service_policies: effective-dated policy versions (procurement
 *    profile, approval workflows, finance tolerances, import rules). A draft
 *    is approved by a second person and is immutable afterwards.
 *  - language_role_assignments: the named-reviewer register (reviewer per
 *    language, release authority) with dates, reason and two-person
 *    confirmation.
 *  - rehearsal columns on language_term_imports: a full commit run inside a
 *    rolled-back transaction, in place of a staging environment.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $permissions = ['language.settings.view', 'language.settings.manage'];

    public function up(): void
    {
        Schema::create('language_service_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft'); // draft | approved | discarded
            $table->date('effective_from');
            $table->json('settings');
            // Workshop minute, board resolution or policy clause the version implements.
            $table->string('policy_reference', 255)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by');
            // Last editor of the draft; neither they nor the creator may approve it.
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('discarded_by')->nullable();
            $table->timestamp('discarded_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'version']);
            $table->index(['tenant_id', 'status', 'effective_from']);
        });

        Schema::create('language_role_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30); // reviewer | release_authority
            $table->string('language', 10)->nullable(); // required for reviewer
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->text('reason');
            $table->string('policy_reference', 255)->nullable();
            $table->string('status', 20)->default('pending'); // pending | active | rejected | revoked
            $table->unsignedBigInteger('assigned_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'role', 'language', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::table('language_term_imports', function (Blueprint $table): void {
            $table->char('rehearsed_plan_hash', 64)->nullable();
            $table->json('rehearsal_result')->nullable();
            $table->unsignedBigInteger('rehearsed_by')->nullable();
            $table->timestamp('rehearsed_at')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX language_role_assignments_one_open
                ON language_role_assignments (tenant_id, user_id, role, COALESCE(language, ''))
                WHERE status IN ('pending', 'active')");

            foreach (['language_service_policies', 'language_role_assignments'] as $t) {
                DB::statement("GRANT SELECT, INSERT, UPDATE ON TABLE {$t} TO app_user");
                DB::statement("GRANT USAGE, SELECT ON SEQUENCE {$t}_id_seq TO app_user");
            }
        }

        foreach ($this->permissions as $name) {
            foreach (['sanctum', 'web'] as $guard) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => $guard]);
            }
        }

        app(CanonicalRoleManager::class)->synchronize();
    }

    public function down(): void
    {
        Schema::table('language_term_imports', function (Blueprint $table): void {
            $table->dropColumn(['rehearsed_plan_hash', 'rehearsal_result', 'rehearsed_by', 'rehearsed_at']);
        });
        Schema::dropIfExists('language_role_assignments');
        Schema::dropIfExists('language_service_policies');

        Permission::whereIn('name', $this->permissions)->delete();

        app(CanonicalRoleManager::class)->synchronize();
    }
};
