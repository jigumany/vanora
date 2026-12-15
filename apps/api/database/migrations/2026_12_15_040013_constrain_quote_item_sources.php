<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE quote_request_items ADD CONSTRAINT quote_items_source_check CHECK (source IN ('standard','customer','operator'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE quote_request_items DROP CONSTRAINT IF EXISTS quote_items_source_check');
    }
};
