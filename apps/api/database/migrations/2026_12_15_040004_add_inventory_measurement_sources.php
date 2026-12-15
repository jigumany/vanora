<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_request_items', function (Blueprint $table): void {
            $table->string('measurement_source', 32)->default('customer_reported');
            $table->boolean('stackable')->nullable();
        });
        DB::statement("ALTER TABLE quote_request_items ADD CONSTRAINT quote_items_measurement_source_check CHECK (measurement_source IN ('catalogue_estimate','customer_reported','operator_measured'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE quote_request_items DROP CONSTRAINT IF EXISTS quote_items_measurement_source_check');
        Schema::table('quote_request_items', function (Blueprint $table): void {
            $table->dropColumn(['measurement_source', 'stackable']);
        });
    }
};
