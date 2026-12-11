<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Translation PRD §10–§11 (E1-01 terminology slice, E5-01): the Master
 * Translation Register. Concepts carry a stable external ID; each language
 * value is a separately approved, append-only revision; releases are
 * immutable snapshots of approved values; imports keep their preview plan
 * and input hash so a commit is idempotent. Additive only.
 */
return new class extends Migration
{
    private array $grantTables = [
        'language_term_domains', 'language_term_imports', 'language_term_concepts',
        'language_term_variants', 'language_term_releases', 'language_term_release_entries',
    ];

    private array $appendOnlyTables = ['language_term_releases', 'language_term_release_entries'];

    public function up(): void
    {
        Schema::create('language_term_domains', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('normalized_name', 120);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'normalized_name']);
        });

        Schema::create('language_term_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('file_type', 10); // csv | xlsx
            $table->char('input_hash', 64);
            $table->string('status', 20)->default('previewed'); // previewed | committed
            // Normalised rows and the per-row classification produced by the dry run.
            $table->json('rows');
            $table->json('summary');
            $table->json('unknown_domains');
            $table->char('plan_hash', 64);
            $table->json('result')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('committed_by')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'input_hash']);
        });

        Schema::create('language_term_concepts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 64);
            $table->foreignId('domain_id')->constrained('language_term_domains')->restrictOnDelete();
            $table->text('definition')->nullable();
            $table->text('usage_note')->nullable();
            $table->string('source_reference', 500)->nullable();
            // Revision number carried by the incoming master file (validated, not trusted).
            $table->unsignedInteger('source_revision')->default(1);
            $table->string('status', 20)->default('active'); // active | deprecated
            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreignId('import_id')->nullable()->constrained('language_term_imports')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'external_id']);
        });

        Schema::create('language_term_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('concept_id')->constrained('language_term_concepts')->restrictOnDelete();
            $table->string('language', 10);
            // preferred | alternative | abbreviation | deprecated | forbidden
            $table->string('variant_type', 20)->default('preferred');
            $table->string('form', 500);
            $table->string('normalized_form', 500);
            $table->string('grammar_note', 500)->nullable();
            $table->text('evidence')->nullable();
            // draft | submitted | approved | rejected | superseded | withdrawn
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('supersedes_variant_id')->nullable()->constrained('language_term_variants')->nullOnDelete();
            $table->foreignId('conflicts_with_variant_id')->nullable()->constrained('language_term_variants')->nullOnDelete();
            $table->text('proposal_reason')->nullable();
            $table->text('cited_passage')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->date('effective_date')->nullable();
            // Historical claims from an imported master file; never confer approval.
            $table->string('legacy_status', 40)->nullable();
            $table->string('legacy_approved_by', 255)->nullable();
            $table->foreignId('import_id')->nullable()->constrained('language_term_imports')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'language', 'status']);
            $table->unique(['concept_id', 'language', 'variant_type', 'revision']);
            $table->index(['tenant_id', 'normalized_form']);
        });

        Schema::create('language_term_releases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('release_number');
            $table->string('label', 120);
            $table->text('notes')->nullable();
            $table->char('manifest_hash', 64);
            $table->unsignedInteger('entry_count');
            $table->foreignId('rollback_of_release_id')->nullable()->constrained('language_term_releases')->restrictOnDelete();
            $table->unsignedBigInteger('published_by');
            $table->timestamp('published_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'release_number']);
        });

        Schema::create('language_term_release_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('release_id')->constrained('language_term_releases')->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('language_term_variants')->restrictOnDelete();
            $table->foreignId('concept_id')->constrained('language_term_concepts')->restrictOnDelete();
            $table->string('external_id', 64);
            $table->string('domain', 120);
            $table->string('language', 10);
            $table->string('variant_type', 20);
            $table->string('form', 500);
            $table->string('normalized_form', 500);
            $table->text('usage_note')->nullable();
            $table->text('evidence')->nullable();
            $table->unsignedInteger('revision');
            $table->date('effective_date')->nullable();
            $table->unique(['release_id', 'variant_id']);
            $table->index(['release_id', 'language']);
            $table->index(['release_id', 'normalized_form']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // One approved preferred value per concept and language (MTR-02), even under concurrent approvals.
            DB::statement("CREATE UNIQUE INDEX language_term_variants_one_approved_preferred
                ON language_term_variants (concept_id, language)
                WHERE status = 'approved' AND variant_type = 'preferred'");

            foreach ($this->grantTables as $t) {
                // Releases are append-only (MTR-06): the runtime role may never rewrite them.
                $privileges = in_array($t, $this->appendOnlyTables, true) ? 'SELECT, INSERT' : 'SELECT, INSERT, UPDATE, DELETE';
                DB::statement("GRANT {$privileges} ON TABLE {$t} TO app_user");
                DB::statement("GRANT USAGE, SELECT ON SEQUENCE {$t}_id_seq TO app_user");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('language_term_release_entries');
        Schema::dropIfExists('language_term_releases');
        Schema::dropIfExists('language_term_variants');
        Schema::dropIfExists('language_term_concepts');
        Schema::dropIfExists('language_term_imports');
        Schema::dropIfExists('language_term_domains');
    }
};
