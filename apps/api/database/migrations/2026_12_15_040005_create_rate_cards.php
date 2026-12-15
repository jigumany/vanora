<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_cards', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('organisation_service_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['organisation_id', 'is_active']);
        });
        Schema::create('rate_card_versions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('rate_card_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 16)->default('draft');
            $table->string('strategy', 16);
            $table->char('currency', 3);
            $table->string('tax_mode', 16);
            $table->unsignedInteger('tax_rate_basis_points')->default(0);
            $table->jsonb('components');
            $table->unsignedBigInteger('minimum_charge_minor')->default(0);
            $table->timestampTz('effective_from')->nullable();
            $table->timestampTz('effective_until')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();
            $table->unique(['rate_card_id', 'version']);
            $table->index(['status', 'effective_from', 'effective_until']);
        });
        DB::statement("ALTER TABLE rate_card_versions ADD CONSTRAINT rate_card_versions_state_check CHECK (status IN ('draft','published','retired'))");
        DB::statement("ALTER TABLE rate_card_versions ADD CONSTRAINT rate_card_versions_strategy_check CHECK (strategy IN ('fixed','distance','hourly','hybrid'))");
        DB::statement("ALTER TABLE rate_card_versions ADD CONSTRAINT rate_card_versions_tax_check CHECK (tax_mode IN ('none','exclusive','inclusive') AND tax_rate_basis_points <= 100000 AND NOT (tax_mode = 'none' AND tax_rate_basis_points > 0))");
        DB::statement('ALTER TABLE rate_card_versions ADD CONSTRAINT rate_card_versions_dates_check CHECK (effective_until IS NULL OR effective_from IS NULL OR effective_until > effective_from)');
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION vanora_rate_card_version_immutable() RETURNS trigger AS $$
BEGIN
 IF OLD.status IN ('published','retired') THEN
   IF OLD.status = 'published' AND NEW.status = 'retired' AND
      ROW(NEW.rate_card_id,NEW.version,NEW.strategy,NEW.currency,NEW.tax_mode,NEW.tax_rate_basis_points,NEW.components,NEW.minimum_charge_minor,NEW.effective_from,NEW.effective_until,NEW.created_by,NEW.published_at)
      IS NOT DISTINCT FROM
      ROW(OLD.rate_card_id,OLD.version,OLD.strategy,OLD.currency,OLD.tax_mode,OLD.tax_rate_basis_points,OLD.components,OLD.minimum_charge_minor,OLD.effective_from,OLD.effective_until,OLD.created_by,OLD.published_at) THEN
      RETURN NEW;
   END IF;
   RAISE EXCEPTION 'published rate card versions are immutable';
 END IF;
 IF NEW.status = 'published' AND OLD.status <> 'published' THEN
   IF EXISTS (SELECT 1 FROM rate_card_versions v JOIN rate_cards existing_card ON existing_card.id=v.rate_card_id JOIN rate_cards target_card ON target_card.id=NEW.rate_card_id
      WHERE v.id <> NEW.id AND v.status = 'published' AND existing_card.organisation_id=target_card.organisation_id
      AND existing_card.organisation_service_id IS NOT DISTINCT FROM target_card.organisation_service_id
      AND existing_card.vehicle_type_id IS NOT DISTINCT FROM target_card.vehicle_type_id
      AND tstzrange(v.effective_from, v.effective_until, '[)') && tstzrange(NEW.effective_from, NEW.effective_until, '[)')) THEN
      RAISE EXCEPTION 'published rate card versions cannot have overlapping effective dates';
   END IF;
 END IF;
 RETURN NEW;
END; $$ LANGUAGE plpgsql;
CREATE TRIGGER rate_card_version_immutable BEFORE UPDATE ON rate_card_versions FOR EACH ROW EXECUTE FUNCTION vanora_rate_card_version_immutable();
CREATE OR REPLACE FUNCTION vanora_rate_card_version_no_delete() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'rate card versions cannot be deleted'; END; $$ LANGUAGE plpgsql;
CREATE TRIGGER rate_card_version_no_delete BEFORE DELETE ON rate_card_versions FOR EACH ROW EXECUTE FUNCTION vanora_rate_card_version_no_delete();
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS rate_card_version_no_delete ON rate_card_versions; DROP FUNCTION IF EXISTS vanora_rate_card_version_no_delete(); DROP TRIGGER IF EXISTS rate_card_version_immutable ON rate_card_versions; DROP FUNCTION IF EXISTS vanora_rate_card_version_immutable();');
        Schema::dropIfExists('rate_card_versions');
        Schema::dropIfExists('rate_cards');
    }
};
