<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_requests', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('provider_organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('contact_name', 160);
            $t->string('contact_email', 254);
            $t->string('contact_phone', 40)->nullable();
            $t->string('channel', 32);
            $t->foreignId('transport_service_id')->constrained()->restrictOnDelete();
            $t->jsonb('journey');
            $t->date('preferred_date')->nullable();
            $t->string('preferred_time_window', 80)->nullable();
            $t->text('instructions')->nullable();
            $t->jsonb('collection_access');
            $t->jsonb('delivery_access');
            $t->string('status', 32)->default('draft');
            $t->boolean('inventory_confirmed')->default(false);
            $t->string('guest_credential_hash', 64)->nullable();
            $t->timestampTz('guest_expires_at')->nullable();
            $t->timestampTz('contact_verified_at')->nullable();
            $t->string('contact_verification_code_hash', 64)->nullable();
            $t->timestampTz('contact_verification_expires_at')->nullable();
            $t->timestampsTz();
            $t->index(['provider_organisation_id', 'status']);
            $t->index(['guest_credential_hash', 'guest_expires_at']);
        });
        Schema::create('quote_request_items', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('quote_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('inventory_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('source', 24);
            $t->string('snapshot_code', 80)->nullable();
            $t->string('snapshot_name', 180);
            $t->jsonb('snapshot')->default('{}');
            $t->unsignedInteger('quantity');
            $t->integer('length_mm')->nullable();
            $t->integer('width_mm')->nullable();
            $t->integer('height_mm')->nullable();
            $t->bigInteger('weight_grams')->nullable();
            $t->boolean('weight_known')->default(false);
            $t->boolean('fragile')->default(false);
            $t->boolean('requires_disassembly')->default(false);
            $t->jsonb('handling_requirements')->default('[]');
            $t->boolean('manual_review_required')->default(false);
            $t->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_request_items');
        Schema::dropIfExists('quote_requests');
    }
};
