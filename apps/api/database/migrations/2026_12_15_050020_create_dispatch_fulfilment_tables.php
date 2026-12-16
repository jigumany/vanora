<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_allocations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('organisation_id');
            $table->ulid('reservation_group')->nullable();
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->unsignedBigInteger('driver_workforce_id')->nullable();
            $table->string('status', 24)->default('allocated');
            $table->unsignedBigInteger('allocated_by')->nullable();
            $table->timestampTz('allocated_at')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->text('reassignment_reason')->nullable();
            $table->boolean('capacity_manual_override')->default(false);
            $table->text('capacity_override_reason')->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'id']);
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['organisation_id', 'vehicle_id'])->references(['organisation_id', 'id'])->on('vehicles')->restrictOnDelete();
            $table->foreign(['organisation_id', 'driver_workforce_id'])->references(['organisation_id', 'id'])->on('workforce_profiles')->restrictOnDelete();
            $table->foreign('allocated_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['organisation_id', 'booking_id', 'status']);
        });
        DB::statement("ALTER TABLE booking_allocations ADD CONSTRAINT booking_allocations_status_check CHECK (status IN ('allocated','reassigned','cancelled','completed','released'))");
        DB::statement("CREATE UNIQUE INDEX booking_allocations_one_active ON booking_allocations (organisation_id, booking_id) WHERE status = 'allocated'");
        Schema::create('booking_allocation_crew', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('allocation_id');
            $table->unsignedBigInteger('workforce_id');
            $table->unsignedBigInteger('organisation_id');
            $table->timestampsTz();
            $table->foreign(['organisation_id', 'allocation_id'])->references(['organisation_id', 'id'])->on('booking_allocations')->restrictOnDelete();
            $table->foreign(['organisation_id', 'workforce_id'])->references(['organisation_id', 'id'])->on('workforce_profiles')->restrictOnDelete();
            $table->unique(['allocation_id', 'workforce_id']);
        });
        Schema::create('booking_fulfilment_events', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('organisation_id');
            $table->unsignedBigInteger('allocation_id')->nullable();
            $table->unsignedBigInteger('stop_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('event_type', 48);
            $table->string('status', 24)->default('recorded');
            $table->timestampTz('occurred_at');
            $table->timestampTz('recorded_at');
            $table->string('recipient_name')->nullable();
            $table->string('confirmation_method', 32)->nullable();
            $table->text('notes')->nullable();
            $table->jsonb('details')->default('{}');
            $table->timestampsTz();
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['organisation_id', 'allocation_id'])->references(['organisation_id', 'id'])->on('booking_allocations')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['organisation_id', 'booking_id', 'event_type']);
        });
        DB::statement("ALTER TABLE booking_fulfilment_events ADD CONSTRAINT booking_fulfilment_events_type_check CHECK (event_type IN ('job_started','collection_confirmed','collection_failed','in_transit','delivery_confirmed','delivery_failed','completed'))");
        Schema::create('booking_operational_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('organisation_id');
            $table->unsignedBigInteger('reported_by')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->string('category', 48);
            $table->string('severity', 16)->default('normal');
            $table->string('status', 24)->default('open');
            $table->text('description');
            $table->text('resolution_notes')->nullable();
            $table->timestampTz('reported_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign('reported_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('assigned_to')->references('id')->on('users')->nullOnDelete();
            $table->foreign('resolved_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['organisation_id', 'booking_id', 'status']);
        });
        DB::statement("ALTER TABLE booking_operational_exceptions ADD CONSTRAINT booking_operational_exceptions_status_check CHECK (status IN ('open','resolved','dismissed'))");
        DB::statement("ALTER TABLE booking_operational_exceptions ADD CONSTRAINT booking_operational_exceptions_severity_check CHECK (severity IN ('low','normal','high','critical'))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_protect_booking_stop_snapshot() RETURNS trigger AS $$
            BEGIN
                IF (NEW.booking_id, NEW.position, NEW.type, NEW.location_snapshot, NEW.requested_at, NEW.created_at)
                    IS DISTINCT FROM (OLD.booking_id, OLD.position, OLD.type, OLD.location_snapshot, OLD.requested_at, OLD.created_at) THEN
                    RAISE EXCEPTION 'booking stop location snapshots are immutable';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER booking_stops_snapshot_immutable BEFORE UPDATE ON booking_stops FOR EACH ROW EXECUTE FUNCTION vanora_protect_booking_stop_snapshot();
            CREATE OR REPLACE FUNCTION vanora_protect_booking_fulfilment_event() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'booking fulfilment events are immutable'; END; $$ LANGUAGE plpgsql;
            CREATE TRIGGER booking_fulfilment_events_immutable BEFORE UPDATE OR DELETE ON booking_fulfilment_events FOR EACH ROW EXECUTE FUNCTION vanora_protect_booking_fulfilment_event();
            CREATE TRIGGER booking_status_history_immutable BEFORE UPDATE OR DELETE ON booking_status_history FOR EACH ROW EXECUTE FUNCTION vanora_protect_booking_history();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS booking_status_history_immutable ON booking_status_history; DROP TRIGGER IF EXISTS booking_fulfilment_events_immutable ON booking_fulfilment_events; DROP TRIGGER IF EXISTS booking_stops_snapshot_immutable ON booking_stops; DROP FUNCTION IF EXISTS vanora_protect_booking_fulfilment_event(); DROP FUNCTION IF EXISTS vanora_protect_booking_stop_snapshot()');
        DB::statement('DROP INDEX IF EXISTS booking_allocations_one_active');
        Schema::dropIfExists('booking_operational_exceptions');
        Schema::dropIfExists('booking_fulfilment_events');
        Schema::dropIfExists('booking_allocation_crew');
        Schema::dropIfExists('booking_allocations');
    }
};
