<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_request_images', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('provider_organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->unsignedBigInteger('quote_request_id');
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 40)->default('intelligence');
            $table->string('original_storage_key', 500)->nullable();
            $table->string('prepared_storage_key', 500)->nullable();
            $table->string('thumbnail_storage_key', 500)->nullable();
            $table->string('original_filename', 180)->nullable();
            $table->string('mime_type', 80);
            $table->unsignedBigInteger('file_size_bytes');
            $table->unsignedInteger('width_px')->nullable();
            $table->unsignedInteger('height_px')->nullable();
            $table->char('content_sha256', 64);
            $table->string('processing_status', 24)->default('pending');
            $table->string('security_status', 24)->default('quarantined');
            $table->string('rejection_reason', 100)->nullable();
            $table->timestampTz('original_retention_expires_at')->nullable();
            $table->timestampTz('prepared_retention_expires_at')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampsTz();
            $table->unique(['quote_request_id', 'content_sha256'], 'quote_images_request_sha_unique');
            $table->unique(['provider_organisation_id', 'id'], 'quote_images_org_id_unique');
            $table->unique(['provider_organisation_id', 'quote_request_id', 'id'], 'quote_images_org_request_id_unique');
            $table->foreign(['provider_organisation_id', 'quote_request_id'], 'quote_images_org_request_fk')
                ->references(['provider_organisation_id', 'id'])->on('quote_requests')->cascadeOnDelete();
            $table->index(['provider_organisation_id', 'processing_status']);
            $table->index(['original_retention_expires_at', 'deleted_at'], 'quote_images_original_retention_idx');
            $table->index(['prepared_retention_expires_at', 'deleted_at'], 'quote_images_prepared_retention_idx');
        });

        Schema::create('inventory_analysis_requests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('provider_organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->unsignedBigInteger('quote_request_id');
            $table->string('idempotency_key_hash', 64);
            $table->string('input_fingerprint', 64);
            $table->unsignedInteger('input_version')->default(1);
            $table->string('provider', 40);
            $table->string('model_identifier', 120);
            $table->string('prompt_version', 40);
            $table->string('schema_version', 20)->default('1');
            $table->string('status', 32)->default('pending');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->string('provider_request_reference', 160)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedBigInteger('estimated_cost_microusd')->nullable();
            $table->string('error_classification', 48)->nullable();
            $table->jsonb('result_summary')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['quote_request_id', 'idempotency_key_hash'], 'analysis_request_idem_unique');
            $table->unique(['provider_organisation_id', 'id'], 'analysis_org_id_unique');
            $table->unique(['provider_organisation_id', 'quote_request_id', 'id'], 'analysis_org_request_id_unique');
            $table->foreign(['provider_organisation_id', 'quote_request_id'], 'analysis_org_request_fk')
                ->references(['provider_organisation_id', 'id'])->on('quote_requests')->cascadeOnDelete();
            $table->index(['provider_organisation_id', 'status', 'created_at']);
            $table->index(['quote_request_id', 'created_at']);
            $table->index(['quote_request_id', 'input_fingerprint']);
        });

        Schema::create('inventory_analysis_images', function (Blueprint $table): void {
            $table->unsignedBigInteger('provider_organisation_id');
            $table->unsignedBigInteger('quote_request_id');
            $table->unsignedBigInteger('analysis_request_id');
            $table->unsignedBigInteger('quote_request_image_id');
            $table->primary(['analysis_request_id', 'quote_request_image_id']);
            $table->foreign(['provider_organisation_id', 'quote_request_id'], 'analysis_images_org_request_fk')
                ->references(['provider_organisation_id', 'id'])->on('quote_requests')->cascadeOnDelete();
            $table->foreign(['provider_organisation_id', 'quote_request_id', 'analysis_request_id'], 'analysis_images_org_analysis_fk')
                ->references(['provider_organisation_id', 'quote_request_id', 'id'])->on('inventory_analysis_requests')->cascadeOnDelete();
            $table->foreign(['provider_organisation_id', 'quote_request_id', 'quote_request_image_id'], 'analysis_images_org_image_fk')
                ->references(['provider_organisation_id', 'quote_request_id', 'id'])->on('quote_request_images')->cascadeOnDelete();
        });

        Schema::create('inventory_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('provider_organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->unsignedBigInteger('quote_request_id');
            $table->unsignedBigInteger('analysis_request_id');
            $table->foreignId('inventory_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->jsonb('candidate_item_public_ids')->default('[]');
            $table->string('label', 180);
            $table->string('normalized_label', 180);
            $table->string('category', 80)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('recognition_confidence', 16);
            $table->string('size_class', 32)->nullable();
            $table->jsonb('source_image_public_ids')->default('[]');
            $table->jsonb('handling_flags')->default('[]');
            $table->jsonb('measurement_estimate')->nullable();
            $table->jsonb('customer_measurements')->nullable();
            $table->boolean('requires_review')->default(true);
            $table->string('review_reason', 240)->nullable();
            $table->string('duplicate_group_key', 64)->nullable();
            $table->string('status', 24)->default('suggested');
            $table->boolean('confirmed')->default(false);
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('duplicate_resolution', 16)->nullable();
            $table->timestampsTz();
            $table->unique(['provider_organisation_id', 'id'], 'suggestions_org_id_unique');
            $table->foreign(['provider_organisation_id', 'quote_request_id'], 'suggestions_org_request_fk')
                ->references(['provider_organisation_id', 'id'])->on('quote_requests')->cascadeOnDelete();
            $table->foreign(['provider_organisation_id', 'analysis_request_id'], 'suggestions_org_analysis_fk')
                ->references(['provider_organisation_id', 'id'])->on('inventory_analysis_requests')->cascadeOnDelete();
            $table->foreign(['provider_organisation_id', 'quote_request_id', 'analysis_request_id'], 'suggestions_org_request_analysis_fk')
                ->references(['provider_organisation_id', 'quote_request_id', 'id'])->on('inventory_analysis_requests')->cascadeOnDelete();
            $table->index(['quote_request_id', 'analysis_request_id', 'status']);
        });

        Schema::create('inventory_item_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('alias', 180);
            $table->string('normalized_alias', 180)->unique();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('inventory_item_id');
        });

        Schema::create('inventory_analysis_usage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->unsignedBigInteger('analysis_request_id')->unique();
            $table->string('provider', 40);
            $table->string('model_identifier', 120);
            $table->unsignedInteger('image_count');
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedBigInteger('estimated_cost_microusd')->nullable();
            $table->string('outcome', 24);
            $table->timestampTz('recorded_at');
            $table->foreign(['provider_organisation_id', 'analysis_request_id'], 'analysis_usage_org_analysis_fk')
                ->references(['provider_organisation_id', 'id'])->on('inventory_analysis_requests')->cascadeOnDelete();
            $table->index(['provider_organisation_id', 'recorded_at']);
            $table->index('recorded_at');
        });

        Schema::create('inventory_analysis_budgets', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_type', 16);
            $table->string('scope_key', 80);
            $table->date('period_start');
            $table->unsignedInteger('analysis_count')->default(0);
            $table->unsignedBigInteger('estimated_cost_microusd')->default(0);
            $table->timestampsTz();
            $table->unique(['scope_type', 'scope_key', 'period_start'], 'analysis_budget_scope_period_unique');
        });

        DB::statement("CREATE UNIQUE INDEX inventory_analysis_one_active_per_quote ON inventory_analysis_requests (quote_request_id) WHERE status IN ('pending', 'preparing_images', 'queued', 'processing')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS inventory_analysis_one_active_per_quote');
        Schema::dropIfExists('inventory_analysis_budgets');
        Schema::dropIfExists('inventory_analysis_usage');
        Schema::dropIfExists('inventory_item_aliases');
        Schema::dropIfExists('inventory_suggestions');
        Schema::dropIfExists('inventory_analysis_images');
        Schema::dropIfExists('inventory_analysis_requests');
        Schema::dropIfExists('quote_request_images');
    }
};
