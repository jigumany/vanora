<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_number_sequences', function (Blueprint $table): void {
            $table->foreignId('provider_organisation_id')->primary()->constrained('organisations')->cascadeOnDelete();
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestampsTz();
        });

        Schema::create('quotations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('provider_organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->unsignedBigInteger('quote_request_id');
            $table->string('quote_number', 40);
            $table->unsignedInteger('latest_revision')->default(0);
            $table->string('status', 24)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['provider_organisation_id', 'id']);
            $table->unique(['provider_organisation_id', 'quote_number']);
            $table->foreign(['provider_organisation_id', 'quote_request_id'])
                ->references(['provider_organisation_id', 'id'])->on('quote_requests')->restrictOnDelete();
            $table->index(['provider_organisation_id', 'status', 'created_at']);
        });

        Schema::create('quotation_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision_number');
            $table->string('type', 20);
            $table->string('status', 24)->default('draft');
            $table->char('currency', 3)->default('GBP');
            $table->unsignedBigInteger('subtotal_minor')->default(0);
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->foreignId('rate_card_version_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('snapshot');
            $table->string('terms_version', 40);
            $table->text('customer_terms');
            $table->timestampTz('valid_until')->nullable();
            $table->timestampTz('issued_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['quotation_id', 'revision_number']);
            $table->unique(['quotation_id', 'id'], 'quotation_revisions_quote_id_id_unique');
            $table->index(['status', 'valid_until']);
        });

        Schema::create('quotation_line_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_revision_id')->constrained('quotation_revisions')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('code', 80);
            $table->string('description', 240);
            $table->string('quantity', 40);
            $table->string('unit', 30);
            $table->bigInteger('unit_rate_minor');
            $table->bigInteger('net_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->jsonb('metadata')->default('{}');
            $table->timestampsTz();
            $table->unique(['quotation_revision_id', 'position']);
        });

        Schema::create('quotation_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('quotation_revision_id')->unique();
            $table->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('accepted_amount_minor');
            $table->char('currency', 3);
            $table->string('terms_version', 40);
            $table->timestampTz('accepted_at');
            $table->timestampsTz();
            $table->unique('quotation_id');
            $table->foreign(['quotation_id', 'quotation_revision_id'], 'quotation_acceptance_quote_revision_fk')
                ->references(['quotation_id', 'id'])->on('quotation_revisions')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_protect_quotation_revision_snapshot() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' AND OLD.status <> 'draft' THEN
                    RAISE EXCEPTION 'issued quotation revisions cannot be deleted';
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.status <> 'draft' AND
                    (NEW.quotation_id, NEW.revision_number, NEW.type, NEW.currency, NEW.subtotal_minor,
                     NEW.discount_minor, NEW.tax_minor, NEW.total_minor, NEW.rate_card_version_id,
                     NEW.snapshot, NEW.terms_version, NEW.customer_terms, NEW.valid_until, NEW.issued_at,
                     NEW.created_by, NEW.created_at) IS DISTINCT FROM
                    (OLD.quotation_id, OLD.revision_number, OLD.type, OLD.currency, OLD.subtotal_minor,
                     OLD.discount_minor, OLD.tax_minor, OLD.total_minor, OLD.rate_card_version_id,
                     OLD.snapshot, OLD.terms_version, OLD.customer_terms, OLD.valid_until, OLD.issued_at,
                     OLD.created_by, OLD.created_at) THEN
                    RAISE EXCEPTION 'issued quotation revision snapshots are immutable';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER quotation_revisions_immutable
                BEFORE UPDATE OR DELETE ON quotation_revisions
                FOR EACH ROW EXECUTE FUNCTION vanora_protect_quotation_revision_snapshot();

            CREATE OR REPLACE FUNCTION vanora_protect_issued_quotation_lines() RETURNS trigger AS $$
            DECLARE revision_status text;
            BEGIN
                SELECT status INTO revision_status FROM quotation_revisions
                    WHERE id = COALESCE(NEW.quotation_revision_id, OLD.quotation_revision_id);
                IF revision_status IS DISTINCT FROM 'draft' THEN
                    RAISE EXCEPTION 'issued quotation line items are immutable';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER quotation_line_items_immutable
                BEFORE INSERT OR UPDATE OR DELETE ON quotation_line_items
                FOR EACH ROW EXECUTE FUNCTION vanora_protect_issued_quotation_lines();

            CREATE OR REPLACE FUNCTION vanora_protect_quotation_acceptance() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'quotation acceptance records are immutable';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER quotation_acceptances_immutable
                BEFORE UPDATE OR DELETE ON quotation_acceptances
                FOR EACH ROW EXECUTE FUNCTION vanora_protect_quotation_acceptance();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS quotation_acceptances_immutable ON quotation_acceptances; DROP FUNCTION IF EXISTS vanora_protect_quotation_acceptance(); DROP TRIGGER IF EXISTS quotation_line_items_immutable ON quotation_line_items; DROP FUNCTION IF EXISTS vanora_protect_issued_quotation_lines(); DROP TRIGGER IF EXISTS quotation_revisions_immutable ON quotation_revisions; DROP FUNCTION IF EXISTS vanora_protect_quotation_revision_snapshot()');
        Schema::dropIfExists('quotation_acceptances');
        Schema::dropIfExists('quotation_line_items');
        Schema::dropIfExists('quotation_revisions');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('quotation_number_sequences');
    }
};
