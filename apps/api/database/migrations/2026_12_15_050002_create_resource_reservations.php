<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        Schema::create('resource_reservations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->string('resource_type', 16);
            $table->string('resource_role', 16)->nullable();
            $table->unsignedBigInteger('resource_id');
            $table->unsignedBigInteger('physical_user_id')->nullable();
            $table->ulid('reservation_group');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 16)->default('held');
            $table->timestampTz('hold_expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->string('release_reason', 120)->nullable();
            $table->timestampsTz();
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->index(['organisation_id', 'booking_id', 'status']);
            $table->index(['status', 'hold_expires_at']);
        });
        DB::statement("ALTER TABLE resource_reservations ADD CONSTRAINT resource_reservations_type_check CHECK (resource_type IN ('vehicle','workforce'))");
        DB::statement("ALTER TABLE resource_reservations ADD CONSTRAINT resource_reservations_status_check CHECK (status IN ('held','confirmed','released','expired','cancelled'))");
        DB::statement('ALTER TABLE resource_reservations ADD CONSTRAINT resource_reservations_interval_check CHECK (ends_at > starts_at)');
        DB::statement("ALTER TABLE resource_reservations ADD CONSTRAINT resource_reservations_identity_check CHECK ((resource_type = 'vehicle' AND physical_user_id IS NULL AND resource_role IS NULL) OR (resource_type = 'workforce' AND physical_user_id IS NOT NULL AND resource_role IN ('driver','assistant')))");
        DB::statement(<<<'SQL'
            ALTER TABLE resource_reservations ADD CONSTRAINT resource_reservations_resource_overlap
            EXCLUDE USING gist (organisation_id WITH =, resource_type WITH =, resource_id WITH =,
                tstzrange(starts_at, ends_at, '[)') WITH &&)
            WHERE (status IN ('held','confirmed'))
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE resource_reservations ADD CONSTRAINT resource_reservations_person_overlap
            EXCLUDE USING gist (physical_user_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&)
            WHERE (resource_type = 'workforce' AND status IN ('held','confirmed'))
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_validate_reservation_resource() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM resource_reservations r WHERE r.organisation_id = NEW.organisation_id AND r.reservation_group = NEW.reservation_group AND r.booking_id <> NEW.booking_id) THEN
                    RAISE EXCEPTION 'reservation group cannot span bookings' USING ERRCODE = '23514';
                END IF;
                IF NEW.resource_type = 'vehicle' THEN
                    IF NOT EXISTS (SELECT 1 FROM vehicles WHERE id = NEW.resource_id AND organisation_id = NEW.organisation_id) THEN RAISE EXCEPTION 'invalid tenant vehicle' USING ERRCODE = '23503'; END IF;
                    NEW.physical_user_id := NULL;
                ELSE
                    IF NOT EXISTS (SELECT 1 FROM workforce_profiles w JOIN organisation_memberships m ON m.id = w.membership_id AND m.organisation_id = w.organisation_id WHERE w.id = NEW.resource_id AND w.organisation_id = NEW.organisation_id) THEN RAISE EXCEPTION 'invalid tenant workforce resource' USING ERRCODE = '23503'; END IF;
                    SELECT user_id INTO NEW.physical_user_id FROM workforce_profiles w JOIN organisation_memberships m ON m.id = w.membership_id WHERE w.id = NEW.resource_id AND w.organisation_id = NEW.organisation_id;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER resource_reservation_resource_owner BEFORE INSERT OR UPDATE ON resource_reservations FOR EACH ROW EXECUTE FUNCTION vanora_validate_reservation_resource();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS resource_reservation_resource_owner ON resource_reservations');
        DB::statement('DROP FUNCTION IF EXISTS vanora_validate_reservation_resource()');
        Schema::dropIfExists('resource_reservations');
    }
};
