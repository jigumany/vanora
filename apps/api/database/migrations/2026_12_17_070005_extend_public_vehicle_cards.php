<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisation_service_vehicle_types', function (Blueprint $table): void {
            $table->string('website_title', 160)->nullable();
            $table->string('website_capacity_label', 160)->nullable();
            $table->text('website_description')->nullable();
            $table->jsonb('website_equipment')->nullable();
            $table->unsignedSmallInteger('website_display_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('organisation_service_vehicle_types', function (Blueprint $table): void {
            $table->dropColumn(['website_title', 'website_capacity_label', 'website_description', 'website_equipment', 'website_display_order']);
        });
    }
};
