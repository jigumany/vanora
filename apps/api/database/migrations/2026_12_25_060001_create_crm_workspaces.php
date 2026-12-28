<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->string('invoice_number', 40);
            $table->string('status', 20)->default('issued');
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->jsonb('customer_snapshot');
            $table->jsonb('booking_snapshot');
            $table->timestampTz('issued_at');
            $table->timestampTz('due_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'booking_id']);
            $table->unique(['organisation_id', 'invoice_number']);
            $table->index(['organisation_id', 'status', 'issued_at']);
        });

        Schema::create('invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description', 240);
            $table->decimal('quantity', 12, 3)->default(1);
            $table->unsignedBigInteger('unit_amount_minor');
            $table->unsignedBigInteger('total_minor');
            $table->timestampsTz();
            $table->unique(['invoice_id', 'position']);
        });
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_amount_check CHECK (subtotal_minor >= 0 AND tax_minor >= 0 AND total_minor >= 0)');
        DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_amount_check CHECK (unit_amount_minor >= 0 AND total_minor >= 0 AND quantity > 0)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_invoice_records_immutable() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'issued invoices and lines are immutable'; END; $$ LANGUAGE plpgsql;
            CREATE TRIGGER invoices_immutable BEFORE UPDATE OR DELETE ON invoices FOR EACH ROW EXECUTE FUNCTION vanora_invoice_records_immutable();
            CREATE TRIGGER invoice_lines_immutable BEFORE UPDATE OR DELETE ON invoice_lines FOR EACH ROW EXECUTE FUNCTION vanora_invoice_records_immutable();
            SQL);

        Schema::create('crm_conversations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->string('customer_key', 64);
            $table->string('customer_name', 160);
            $table->string('customer_email');
            $table->string('channel', 16);
            $table->string('subject', 200)->nullable();
            $table->unsignedBigInteger('quote_request_id')->nullable();
            $table->unsignedBigInteger('quotation_id')->nullable();
            $table->foreignId('booking_id')->nullable();
            $table->foreign(['organisation_id', 'booking_id'])->references(['provider_organisation_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['organisation_id', 'quotation_id'])->references(['provider_organisation_id', 'id'])->on('quotations')->restrictOnDelete();
            $table->timestampTz('last_message_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'public_id']);
            $table->unique(['organisation_id', 'id']);
            $table->unique(['organisation_id', 'customer_key', 'channel', 'quote_request_id'], 'crm_conversations_customer_thread_unique');
            $table->foreign(['organisation_id', 'quote_request_id'])->references(['provider_organisation_id', 'id'])->on('quote_requests')->restrictOnDelete();
            $table->index(['organisation_id', 'last_message_at']);
        });

        Schema::create('crm_messages', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('conversation_id')->constrained('crm_conversations')->cascadeOnDelete();
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 16);
            $table->string('direction', 12);
            $table->string('delivery_status', 20)->default('draft');
            $table->string('subject', 200)->nullable();
            $table->text('body');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['organisation_id', 'conversation_id'])->references(['organisation_id', 'id'])->on('crm_conversations')->cascadeOnDelete();
            $table->index(['organisation_id', 'conversation_id', 'created_at']);
        });
        DB::statement("ALTER TABLE crm_conversations ADD CONSTRAINT crm_conversations_channel_check CHECK (channel IN ('email', 'whatsapp'))");
        DB::statement("ALTER TABLE crm_messages ADD CONSTRAINT crm_messages_kind_check CHECK (kind IN ('draft', 'note', 'email', 'whatsapp'))");
        DB::statement("ALTER TABLE crm_messages ADD CONSTRAINT crm_messages_direction_check CHECK (direction IN ('inbound', 'outbound'))");
        DB::statement("ALTER TABLE crm_messages ADD CONSTRAINT crm_messages_delivery_status_check CHECK (delivery_status IN ('draft', 'internal', 'queued', 'sent', 'delivered', 'read', 'failed', 'not_configured'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_messages');
        Schema::dropIfExists('crm_conversations');
        DB::unprepared('DROP TRIGGER IF EXISTS invoice_lines_immutable ON invoice_lines; DROP TRIGGER IF EXISTS invoices_immutable ON invoices; DROP FUNCTION IF EXISTS vanora_invoice_records_immutable()');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
