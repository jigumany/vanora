<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE quote_request_items DROP CONSTRAINT IF EXISTS quote_items_measurement_source_check');
        DB::statement("ALTER TABLE quote_request_items ADD CONSTRAINT quote_items_measurement_source_check CHECK (measurement_source IN ('catalogue_estimate','customer_reported','operator_measured','unknown'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE quote_request_items SET measurement_source='customer_reported' WHERE measurement_source='unknown'");
        DB::statement('ALTER TABLE quote_request_items DROP CONSTRAINT IF EXISTS quote_items_measurement_source_check');
        DB::statement("ALTER TABLE quote_request_items ADD CONSTRAINT quote_items_measurement_source_check CHECK (measurement_source IN ('catalogue_estimate','customer_reported','operator_measured'))");
    }
};
