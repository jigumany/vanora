<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX audit_events_org_timeline_idx ON audit_events (organisation_id, recorded_at DESC, id DESC)');
        DB::statement('CREATE INDEX audit_events_platform_timeline_idx ON audit_events (recorded_at DESC, id DESC)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS audit_events_org_timeline_idx');
        DB::statement('DROP INDEX IF EXISTS audit_events_platform_timeline_idx');
    }
};
