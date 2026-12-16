<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_schedule_changes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('proposed_by')->nullable();
            $table->unsignedBigInteger('accepted_by')->nullable();
            $table->timestampTz('requested_start_at');
            $table->timestampTz('proposed_start_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->string('status', 20)->default('requested');
            $table->text('reason')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampsTz();
            $table->foreign('requested_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('proposed_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('accepted_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['organisation_id', 'booking_id', 'status']);
        });
        DB::statement("ALTER TABLE booking_schedule_changes ADD CONSTRAINT booking_schedule_changes_status_check CHECK (status IN ('requested','proposed','accepted','confirmed','rejected','withdrawn'))");
        DB::statement('ALTER TABLE booking_schedule_changes ADD CONSTRAINT booking_schedule_changes_duration_check CHECK (duration_minutes IS NULL OR duration_minutes BETWEEN 30 AND 1440)');
        Schema::create('booking_change_orders', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('status', 20)->default('draft');
            $table->string('reason', 1000);
            $table->jsonb('scope_changes');
            $table->unsignedBigInteger('previous_total_minor');
            $table->bigInteger('adjustment_minor');
            $table->bigInteger('tax_adjustment_minor')->default(0);
            $table->unsignedBigInteger('revised_total_minor');
            $table->char('currency', 3);
            $table->unsignedBigInteger('proposed_by');
            $table->unsignedBigInteger('accepted_by')->nullable();
            $table->timestampTz('issued_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('rejected_at')->nullable();
            $table->timestampsTz();
            $table->foreign('proposed_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('accepted_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['booking_id', 'revision']);
            $table->unique(['organisation_id', 'booking_id', 'id']);
            $table->index(['organisation_id', 'booking_id', 'status']);
        });
        DB::statement("ALTER TABLE booking_change_orders ADD CONSTRAINT booking_change_orders_status_check CHECK (status IN ('draft','issued','accepted','rejected','expired','withdrawn'))");
        DB::statement('ALTER TABLE booking_change_orders ADD CONSTRAINT booking_change_orders_total_check CHECK (revised_total_minor >= 0)');
        Schema::create('booking_cancellations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('acting_party', 20);
            $table->text('reason');
            $table->string('previous_status', 32);
            $table->unsignedBigInteger('cancellation_charge_minor')->default(0);
            $table->string('policy_basis', 80)->default('no_automatic_penalty');
            $table->timestampTz('cancelled_at');
            $table->timestampsTz();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique('booking_id');
        });
        DB::statement("ALTER TABLE booking_cancellations ADD CONSTRAINT booking_cancellations_party_check CHECK (acting_party IN ('customer','provider'))");
        Schema::create('booking_operational_amendments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('field_group', 32);
            $table->text('reason');
            $table->jsonb('before_snapshot');
            $table->jsonb('after_snapshot');
            $table->timestampTz('created_at');
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['booking_id', 'created_at']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_protect_booking_change_orders() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' AND OLD.status <> 'draft' THEN RAISE EXCEPTION 'issued change orders are immutable'; END IF;
                IF TG_OP = 'UPDATE' AND OLD.status IN ('accepted','rejected') THEN RAISE EXCEPTION 'decided change orders are immutable'; END IF;
                IF TG_OP = 'UPDATE' AND OLD.status <> 'draft' AND
                    (NEW.organisation_id,NEW.booking_id,NEW.revision,NEW.reason,NEW.scope_changes,NEW.previous_total_minor,NEW.adjustment_minor,NEW.tax_adjustment_minor,NEW.revised_total_minor,NEW.currency,NEW.proposed_by,NEW.issued_at,NEW.expires_at,NEW.created_at)
                    IS DISTINCT FROM
                    (OLD.organisation_id,OLD.booking_id,OLD.revision,OLD.reason,OLD.scope_changes,OLD.previous_total_minor,OLD.adjustment_minor,OLD.tax_adjustment_minor,OLD.revised_total_minor,OLD.currency,OLD.proposed_by,OLD.issued_at,OLD.expires_at,OLD.created_at)
                    THEN RAISE EXCEPTION 'issued change order details are immutable'; END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER booking_change_orders_decided_immutable BEFORE UPDATE OR DELETE ON booking_change_orders
                FOR EACH ROW EXECUTE FUNCTION vanora_protect_booking_change_orders();
            CREATE OR REPLACE FUNCTION vanora_protect_booking_history() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'booking history records are immutable'; END; $$ LANGUAGE plpgsql;
            CREATE TRIGGER booking_cancellations_immutable BEFORE UPDATE OR DELETE ON booking_cancellations
                FOR EACH ROW EXECUTE FUNCTION vanora_protect_booking_history();
            CREATE TRIGGER booking_operational_amendments_immutable BEFORE UPDATE OR DELETE ON booking_operational_amendments
                FOR EACH ROW EXECUTE FUNCTION vanora_protect_booking_history();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS booking_operational_amendments_immutable ON booking_operational_amendments; DROP TRIGGER IF EXISTS booking_cancellations_immutable ON booking_cancellations; DROP TRIGGER IF EXISTS booking_change_orders_decided_immutable ON booking_change_orders; DROP FUNCTION IF EXISTS vanora_protect_booking_history(); DROP FUNCTION IF EXISTS vanora_protect_booking_change_orders()');
        Schema::dropIfExists('booking_operational_amendments');
        Schema::dropIfExists('booking_cancellations');
        Schema::dropIfExists('booking_change_orders');
        Schema::dropIfExists('booking_schedule_changes');
    }
};
