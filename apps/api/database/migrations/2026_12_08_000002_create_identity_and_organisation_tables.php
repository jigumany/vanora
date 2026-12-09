<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 160);
            $table->string('legal_name', 200)->nullable();
            $table->string('slug', 160)->unique();
            $table->string('type', 32);
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->char('country_code', 2)->default('GB');
            $table->string('timezone', 64)->default('Europe/London');
            $table->char('currency', 3)->default('GBP');
            $table->string('status', 24)->default('active')->index();
            $table->string('verification_status', 32)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('access_roles', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('scope', 20);
            $table->string('label', 100);
            $table->timestampsTz();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 120)->unique();
            $table->string('description', 200);
            $table->timestampsTz();
        });
        Schema::create('access_role_permissions', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('access_roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });
        Schema::create('user_platform_roles', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('access_roles')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->primary(['user_id', 'role_id']);
        });
        Schema::create('organisation_memberships', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('role_id')->constrained('access_roles')->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestampTz('joined_at')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'user_id']);
            $table->index(['organisation_id', 'status']);
            $table->index(['user_id', 'status']);
        });
        Schema::create('organisation_invitations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->string('email')->index();
            $table->foreignId('role_id')->constrained('access_roles')->restrictOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('expires_at')->index();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['organisation_id', 'email']);
        });
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('organisation_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 120)->index();
            $table->string('subject_type', 120);
            $table->string('subject_id', 64);
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->string('correlation_id', 64)->nullable()->index();
            $table->string('reason', 500)->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('recorded_at')->useCurrent()->index();
        });
        Schema::create('outbox_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('event_type', 160)->index();
            $table->string('aggregate_type', 120);
            $table->string('aggregate_id', 64);
            $table->foreignId('organisation_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('payload_version')->default(1);
            $table->jsonb('payload');
            $table->string('status', 20)->default('pending')->index();
            $table->timestampTz('available_at')->useCurrent()->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('processed_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('organisation_invitations');
        Schema::dropIfExists('organisation_memberships');
        Schema::dropIfExists('user_platform_roles');
        Schema::dropIfExists('access_role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('access_roles');
        Schema::dropIfExists('organisations');
    }
};
