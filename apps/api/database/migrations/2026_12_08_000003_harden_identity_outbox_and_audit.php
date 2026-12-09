<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbox_events', function (Blueprint $table): void {
            $table->timestampTz('locked_at')->nullable()->index();
        });
        DB::statement('CREATE UNIQUE INDEX organisation_invitations_one_pending_email ON organisation_invitations (organisation_id, LOWER(email)) WHERE accepted_at IS NULL AND revoked_at IS NULL');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_prevent_audit_mutation() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'audit_events are append-only';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER audit_events_append_only BEFORE UPDATE OR DELETE ON audit_events
            FOR EACH ROW EXECUTE FUNCTION vanora_prevent_audit_mutation();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_append_only ON audit_events; DROP FUNCTION IF EXISTS vanora_prevent_audit_mutation()');
        DB::statement('DROP INDEX IF EXISTS organisation_invitations_one_pending_email');
        Schema::table('outbox_events', function (Blueprint $table): void {
            $table->dropIndex(['locked_at']);
            $table->dropColumn('locked_at');
        });
    }
};
