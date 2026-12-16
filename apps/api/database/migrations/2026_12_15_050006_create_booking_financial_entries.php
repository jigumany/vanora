<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_financial_entries', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreignId('related_entry_id')->nullable()->constrained('booking_financial_entries')->restrictOnDelete();
            $table->string('kind', 24);
            $table->string('status', 16)->default('confirmed');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('method', 24)->nullable();
            $table->string('external_reference', 120)->nullable();
            $table->string('idempotency_key', 100);
            $table->text('reason');
            $table->text('notes')->nullable();
            $table->timestampTz('occurred_at');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'idempotency_key']);
            $table->index(['booking_id', 'status', 'kind']);
        });
        DB::statement("ALTER TABLE booking_financial_entries ADD CONSTRAINT booking_financial_entries_kind_check CHECK (kind IN ('payment','refund_obligation','refund_paid','correction'))");
        DB::statement("ALTER TABLE booking_financial_entries ADD CONSTRAINT booking_financial_entries_status_check CHECK (status IN ('pending','confirmed','cancelled'))");
        DB::statement('ALTER TABLE booking_financial_entries ADD CONSTRAINT booking_financial_entries_amount_check CHECK (amount_minor > 0)');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_financial_entries_immutable() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'financial entries are immutable'; END; $$ LANGUAGE plpgsql;
            CREATE TRIGGER booking_financial_entries_immutable BEFORE UPDATE OR DELETE ON booking_financial_entries FOR EACH ROW EXECUTE FUNCTION vanora_financial_entries_immutable();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS booking_financial_entries_immutable ON booking_financial_entries; DROP FUNCTION IF EXISTS vanora_financial_entries_immutable()');
        Schema::dropIfExists('booking_financial_entries');
    }
};
