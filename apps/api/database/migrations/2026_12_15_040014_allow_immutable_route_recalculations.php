<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE quote_route_snapshots DROP CONSTRAINT quote_route_input_unique');
        DB::statement('CREATE INDEX quote_route_input_lookup_idx ON quote_route_snapshots (provider_organisation_id, quote_request_id, route_kind, input_hash, created_at DESC)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS quote_route_input_lookup_idx');
        DB::statement('ALTER TABLE quote_route_snapshots ADD CONSTRAINT quote_route_input_unique UNIQUE (provider_organisation_id, quote_request_id, route_kind, input_hash)');
    }
};
