<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_number_sequences', function (Blueprint $table): void {
            $table->foreignId('provider_organisation_id')->primary()->constrained('organisations')->cascadeOnDelete();
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestampsTz();
        });

        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('provider_organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('quote_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('quotation_acceptance_id')->unique()->constrained('quotation_acceptances')->restrictOnDelete();
            $table->foreignId('customer_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('booking_reference', 40);
            $table->string('status', 32)->default('awaiting_confirmation');
            $table->string('allocation_status', 24)->default('unallocated');
            $table->string('fulfilment_status', 24)->default('not_started');
            $table->string('payment_status', 24)->default('unpaid');
            $table->char('currency', 3);
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('current_total_minor');
            $table->jsonb('snapshot');
            $table->timestampTz('requested_start_at')->nullable();
            $table->timestampTz('requested_end_at')->nullable();
            $table->timestampTz('confirmed_start_at')->nullable();
            $table->timestampTz('confirmed_end_at')->nullable();
            $table->timestampTz('operational_start_at')->nullable();
            $table->timestampTz('operational_end_at')->nullable();
            $table->timestampTz('estimated_delivery_start_at')->nullable();
            $table->timestampTz('estimated_delivery_end_at')->nullable();
            $table->timestampTz('actual_collection_at')->nullable();
            $table->timestampTz('actual_delivery_at')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->unique(['provider_organisation_id', 'booking_reference']);
            $table->unique(['provider_organisation_id', 'id']);
            $table->index(['provider_organisation_id', 'status', 'requested_start_at']);
            $table->index(['customer_user_id', 'created_at']);
            $table->foreign(['provider_organisation_id', 'quote_request_id'])
                ->references(['provider_organisation_id', 'id'])->on('quote_requests')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_status_check CHECK (status IN ('awaiting_confirmation','confirmed','in_progress','completed','cancelled','failed'))");
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_allocation_status_check CHECK (allocation_status IN ('unallocated','held','allocated','released','conflict'))");
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_fulfilment_status_check CHECK (fulfilment_status IN ('not_started','collection_due','collected','in_transit','delivery_due','delivered','failed'))");
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_payment_status_check CHECK (payment_status IN ('unpaid','partially_paid','paid','overpaid','refund_pending','refunded'))");
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_requested_window_check CHECK (requested_end_at IS NULL OR requested_start_at IS NULL OR requested_end_at > requested_start_at)');
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_confirmed_window_check CHECK (confirmed_end_at IS NULL OR confirmed_start_at IS NULL OR confirmed_end_at > confirmed_start_at)');
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_operational_window_check CHECK (operational_end_at IS NULL OR operational_start_at IS NULL OR operational_end_at > operational_start_at)');
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_delivery_window_check CHECK (estimated_delivery_end_at IS NULL OR estimated_delivery_start_at IS NULL OR estimated_delivery_end_at > estimated_delivery_start_at)');
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_current_total_check CHECK (current_total_minor >= 0)');

        Schema::create('booking_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('role', 24);
            $table->string('name', 160);
            $table->text('telephone')->nullable();
            $table->string('email')->nullable();
            $table->text('instructions')->nullable();
            $table->jsonb('address_snapshot');
            $table->timestampsTz();
            $table->unique(['booking_id', 'role']);
        });
        DB::statement("ALTER TABLE booking_contacts ADD CONSTRAINT booking_contacts_role_check CHECK (role IN ('collection','delivery','billing'))");

        Schema::create('booking_stops', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('type', 24);
            $table->jsonb('location_snapshot');
            $table->text('instructions')->nullable();
            $table->timestampTz('requested_at')->nullable();
            $table->timestampsTz();
            $table->unique(['booking_id', 'position']);
            $table->unique(['booking_id', 'type']);
        });
        DB::statement("ALTER TABLE booking_stops ADD CONSTRAINT booking_stops_type_check CHECK (type IN ('collection','delivery'))");

        Schema::create('booking_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('dimension', 24);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 240)->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at');
            $table->index(['booking_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_protect_booking_snapshot() RETURNS trigger AS $$
            BEGIN
                IF (NEW.provider_organisation_id, NEW.quote_request_id, NEW.quotation_acceptance_id,
                    NEW.booking_reference, NEW.currency, NEW.total_minor, NEW.snapshot)
                    IS DISTINCT FROM
                   (OLD.provider_organisation_id, OLD.quote_request_id, OLD.quotation_acceptance_id,
                    OLD.booking_reference, OLD.currency, OLD.total_minor, OLD.snapshot) THEN
                    RAISE EXCEPTION 'booking commercial snapshots are immutable';
                END IF;
                IF NEW.customer_user_id IS DISTINCT FROM OLD.customer_user_id AND
                    (OLD.customer_user_id IS NOT NULL OR NOT EXISTS (SELECT 1 FROM quote_requests q WHERE q.id = NEW.quote_request_id AND q.customer_user_id = NEW.customer_user_id)) THEN
                    RAISE EXCEPTION 'booking customer access can only be linked through verified quote request claim';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER bookings_snapshot_immutable BEFORE UPDATE ON bookings
                FOR EACH ROW EXECUTE FUNCTION vanora_protect_booking_snapshot();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS bookings_snapshot_immutable ON bookings; DROP FUNCTION IF EXISTS vanora_protect_booking_snapshot()');
        Schema::dropIfExists('booking_status_history');
        Schema::dropIfExists('booking_stops');
        Schema::dropIfExists('booking_contacts');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_number_sequences');
    }
};
