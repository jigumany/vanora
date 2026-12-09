<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = ['users', 'organisations', 'organisation_memberships', 'organisation_invitations'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_prevent_public_id_update() RETURNS trigger AS $$
            BEGIN
                IF NEW.public_id IS DISTINCT FROM OLD.public_id THEN
                    RAISE EXCEPTION 'public_id is immutable';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            SQL);

        foreach (self::TABLES as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_public_id_immutable BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_public_id_immutable ON {$table}");
        }

        DB::unprepared('DROP FUNCTION IF EXISTS vanora_prevent_public_id_update()');
    }
};
