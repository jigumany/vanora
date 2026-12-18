<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_website_domains', function (Blueprint $table): void {
            $table->id();
            $table->string('hostname', 253)->unique();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->string('verification_token_hash', 64);
            $table->timestampTz('verified_at')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestampsTz();
            $table->index(['organisation_id', 'is_active', 'verified_at']);
        });

        Schema::create('organisation_website_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->unique()->constrained('organisations')->cascadeOnDelete();
            $table->string('brand_name', 160)->nullable();
            $table->string('service_area_label', 160)->nullable();
            $table->string('tagline', 180)->nullable();
            $table->string('headline', 180)->nullable();
            $table->string('supporting_text', 500)->nullable();
            $table->string('brand_palette', 32)->default('mva_blue_lime');
            $table->string('meta_description', 320)->nullable();
            $table->string('contact_email', 254)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('whatsapp_phone', 40)->nullable();
            $table->text('about_content')->nullable();
            $table->text('privacy_content')->nullable();
            $table->text('terms_content')->nullable();
            $table->string('status', 16)->default('draft');
            $table->timestampsTz();
        });

        Schema::create('organisation_website_media', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('title', 160);
            $table->string('alt_text', 250);
            $table->string('storage_key', 512);
            $table->string('mime_type', 40);
            $table->unsignedInteger('width_px');
            $table->unsignedInteger('height_px');
            $table->unsignedInteger('size_bytes');
            $table->string('status', 24)->default('quarantined');
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['organisation_id', 'kind', 'status']);
        });

        Schema::create('organisation_website_reviews', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->string('author_label', 100);
            $table->text('body');
            $table->string('source_label', 80)->default('Customer feedback');
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['organisation_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_website_reviews');
        Schema::dropIfExists('organisation_website_settings');
        Schema::dropIfExists('organisation_website_media');
        Schema::dropIfExists('organisation_website_domains');
    }
};
