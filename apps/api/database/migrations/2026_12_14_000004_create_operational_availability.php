<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('working_intervals', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->string('resource_type', 16);
            $table->unsignedBigInteger('resource_id');
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at_local');
            $table->time('ends_at_local');
            $table->boolean('overnight')->default(false);
            $table->string('timezone', 64)->default('Europe/London');
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['organisation_id', 'resource_type', 'resource_id', 'weekday']);
        });
        DB::statement("ALTER TABLE working_intervals ADD CONSTRAINT working_intervals_resource_check CHECK (resource_type IN ('organisation','depot','vehicle','workforce'))");
        DB::statement('ALTER TABLE working_intervals ADD CONSTRAINT working_intervals_weekday_check CHECK (weekday BETWEEN 0 AND 6)');
        DB::statement('ALTER TABLE working_intervals ADD CONSTRAINT working_intervals_time_check CHECK (starts_at_local <> ends_at_local AND (overnight OR starts_at_local < ends_at_local) AND (NOT overnight OR starts_at_local > ends_at_local))');
        DB::statement('ALTER TABLE working_intervals ADD CONSTRAINT working_intervals_dates_check CHECK (effective_until IS NULL OR effective_from IS NULL OR effective_until >= effective_from)');
        DB::unprepared('CREATE TRIGGER working_intervals_public_id_immutable BEFORE UPDATE ON working_intervals FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()');

        Schema::create('availability_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->string('resource_type', 16);
            $table->unsignedBigInteger('resource_id');
            $table->string('kind', 16);
            $table->string('reason', 120);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->timestampsTz();
            $table->index(['organisation_id', 'resource_type', 'resource_id', 'starts_at', 'ends_at']);
        });
        DB::statement("ALTER TABLE availability_exceptions ADD CONSTRAINT availability_exceptions_resource_check CHECK (resource_type IN ('organisation','depot','vehicle','workforce'))");
        DB::statement("ALTER TABLE availability_exceptions ADD CONSTRAINT availability_exceptions_kind_check CHECK (kind IN ('available','unavailable'))");
        DB::statement('ALTER TABLE availability_exceptions ADD CONSTRAINT availability_exceptions_time_check CHECK (ends_at > starts_at)');
        DB::unprepared('CREATE TRIGGER availability_exceptions_public_id_immutable BEFORE UPDATE ON availability_exceptions FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_validate_availability_resource() RETURNS trigger AS $$
            BEGIN
                IF NEW.resource_type = 'organisation' THEN
                    IF NEW.resource_id <> NEW.organisation_id THEN RAISE EXCEPTION 'foreign organisation resource'; END IF;
                ELSIF NEW.resource_type = 'depot' THEN
                    IF NOT EXISTS (SELECT 1 FROM depots WHERE id = NEW.resource_id AND organisation_id = NEW.organisation_id) THEN RAISE EXCEPTION 'foreign depot resource'; END IF;
                ELSIF NEW.resource_type = 'vehicle' THEN
                    IF NOT EXISTS (SELECT 1 FROM vehicles WHERE id = NEW.resource_id AND organisation_id = NEW.organisation_id) THEN RAISE EXCEPTION 'foreign vehicle resource'; END IF;
                ELSIF NEW.resource_type = 'workforce' THEN
                    IF NOT EXISTS (SELECT 1 FROM workforce_profiles WHERE id = NEW.resource_id AND organisation_id = NEW.organisation_id) THEN RAISE EXCEPTION 'foreign workforce resource'; END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER working_intervals_resource_owner BEFORE INSERT OR UPDATE ON working_intervals FOR EACH ROW EXECUTE FUNCTION vanora_validate_availability_resource();
            CREATE TRIGGER availability_exceptions_resource_owner BEFORE INSERT OR UPDATE ON availability_exceptions FOR EACH ROW EXECUTE FUNCTION vanora_validate_availability_resource();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_exceptions');
        Schema::dropIfExists('working_intervals');
        DB::statement('DROP FUNCTION IF EXISTS vanora_validate_availability_resource()');
    }
};
