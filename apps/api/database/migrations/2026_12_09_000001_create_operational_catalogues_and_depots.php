<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['transport_services', 'vehicle_types', 'equipment_types'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                $table->ulid('public_id')->unique();
                $table->string('code', 64)->unique();
                $table->string('name', 120);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->integer('display_order')->default(0);
                if ($name === 'vehicle_types') {
                    foreach (['internal_length_mm', 'internal_width_mm', 'internal_height_mm', 'door_width_mm', 'door_height_mm'] as $dimension) {
                        $table->integer($dimension)->nullable();
                    }
                    $table->bigInteger('indicative_payload_grams')->nullable();
                    $table->boolean('defaults_are_estimates')->default(true);
                }
                $table->timestampsTz();
                $table->index(['is_active', 'display_order']);
            });
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_display_order_check CHECK (display_order >= 0)");
            DB::unprepared("CREATE TRIGGER {$name}_public_id_immutable BEFORE UPDATE ON {$name} FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()");
        }
        foreach (['internal_length_mm', 'internal_width_mm', 'internal_height_mm', 'door_width_mm', 'door_height_mm', 'indicative_payload_grams'] as $column) {
            DB::statement("ALTER TABLE vehicle_types ADD CONSTRAINT vehicle_types_{$column}_check CHECK ({$column} IS NULL OR {$column} > 0)");
        }
        DB::statement('ALTER TABLE vehicle_types ADD CONSTRAINT vehicle_types_estimates_check CHECK (defaults_are_estimates)');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_prevent_catalogue_code_update() RETURNS trigger AS $$
            BEGIN
                IF NEW.code IS DISTINCT FROM OLD.code THEN
                    RAISE EXCEPTION 'catalogue code is immutable';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            SQL);
        foreach (['transport_services', 'vehicle_types', 'equipment_types'] as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_code_immutable BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION vanora_prevent_catalogue_code_update()");
        }

        Schema::create('organisation_services', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('transport_service_id')->constrained()->restrictOnDelete();
            $table->boolean('is_enabled')->default(true);
            $table->text('public_description')->nullable();
            $table->integer('minimum_notice_minutes')->default(0);
            $table->integer('maximum_advance_days')->nullable();
            $table->integer('minimum_crew_size')->default(1);
            $table->boolean('additional_labour_available')->default(false);
            $table->boolean('manual_review_required')->default(false);
            $table->boolean('same_day_accepted')->default(false);
            $table->timestampsTz();
            $table->unique(['organisation_id', 'transport_service_id']);
            $table->unique(['organisation_id', 'id']);
            $table->index(['organisation_id', 'is_enabled']);
        });
        DB::statement('ALTER TABLE organisation_services ADD CONSTRAINT organisation_services_configuration_check CHECK (minimum_notice_minutes >= 0 AND (maximum_advance_days IS NULL OR maximum_advance_days >= 0) AND minimum_crew_size > 0)');
        Schema::create('organisation_service_vehicle_types', function (Blueprint $table): void {
            $table->foreignId('organisation_service_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_type_id')->constrained()->restrictOnDelete();
            $table->primary(['organisation_service_id', 'vehicle_type_id'], 'organisation_service_vehicle_types_pk');
        });
        Schema::create('depots', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('reference', 64)->nullable();
            $table->string('address_line_1', 180);
            $table->string('address_line_2', 180)->nullable();
            $table->string('city', 120);
            $table->string('county', 120)->nullable();
            $table->string('postcode', 12);
            $table->char('country_code', 2)->default('GB');
            $table->string('timezone', 64)->default('Europe/London');
            $table->string('contact_email', 254)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('status', 16)->default('active');
            $table->boolean('is_primary')->default(false);
            $table->geometry('location', subtype: 'point', srid: 4326)->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'id']);
            $table->unique(['organisation_id', 'reference']);
            $table->index(['organisation_id', 'status']);
        });
        DB::statement("ALTER TABLE depots ADD CONSTRAINT depots_status_check CHECK (status IN ('active','inactive'))");
        DB::statement("ALTER TABLE depots ADD CONSTRAINT depots_primary_active_check CHECK (NOT is_primary OR status = 'active')");
        DB::statement('ALTER TABLE depots ADD CONSTRAINT depots_coordinates_check CHECK (location IS NULL OR (ST_X(location) BETWEEN -180 AND 180 AND ST_Y(location) BETWEEN -90 AND 90))');
        DB::statement('CREATE UNIQUE INDEX depots_one_primary ON depots (organisation_id) WHERE is_primary');
        DB::statement('CREATE INDEX depots_location_gist ON depots USING GIST (location)');
        foreach (['organisation_services', 'depots'] as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_public_id_immutable BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('depots');
        Schema::dropIfExists('organisation_service_vehicle_types');
        Schema::dropIfExists('organisation_services');
        Schema::dropIfExists('equipment_types');
        Schema::dropIfExists('vehicle_types');
        Schema::dropIfExists('transport_services');
        DB::statement('DROP FUNCTION IF EXISTS vanora_prevent_catalogue_code_update()');
    }
};
