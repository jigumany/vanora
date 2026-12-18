<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisation_website_settings', function (Blueprint $table): void {
            $table->text('business_address')->nullable();
            $table->jsonb('opening_hours')->nullable();
            $table->jsonb('social_links')->nullable();
            $table->string('google_business_profile_url', 2048)->nullable();
        });

        Schema::table('organisation_services', function (Blueprint $table): void {
            $table->string('website_title', 160)->nullable();
            $table->unsignedSmallInteger('website_display_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('organisation_services', function (Blueprint $table): void {
            $table->dropColumn(['website_title', 'website_display_order']);
        });

        Schema::table('organisation_website_settings', function (Blueprint $table): void {
            $table->dropColumn(['business_address', 'opening_hours', 'social_links', 'google_business_profile_url']);
        });
    }
};
