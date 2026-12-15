<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('depot_id')->nullable();
            $table->foreignId('vehicle_type_id')->constrained()->restrictOnDelete();
            $table->string('registration_number', 24);
            $table->string('manufacturer', 120)->nullable();
            $table->string('model', 120)->nullable();
            $table->smallInteger('model_year')->nullable();
            $table->string('reference', 64)->nullable();
            foreach (['internal_length_mm', 'internal_width_mm', 'internal_height_mm', 'door_width_mm', 'door_height_mm'] as $dimension) {
                $table->integer($dimension)->nullable();
            }
            $table->bigInteger('usable_payload_grams')->nullable();
            $table->bigInteger('gross_vehicle_weight_grams')->nullable();
            $table->boolean('capacity_verified')->default(false);
            $table->string('status', 24)->default('draft');
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'id']);
            $table->foreign(['organisation_id', 'depot_id'])->references(['organisation_id', 'id'])->on('depots')->restrictOnDelete();
            $table->index(['organisation_id', 'status', 'depot_id']);
        });
        DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_status_check CHECK (status IN ('draft','active','inactive','maintenance','retired'))");
        DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_registration_check CHECK (registration_number = upper(registration_number) AND registration_number !~ '[[:space:]]')");
        DB::statement("CREATE UNIQUE INDEX vehicles_active_registration ON vehicles (organisation_id, registration_number) WHERE status <> 'retired'");
        foreach (['internal_length_mm', 'internal_width_mm', 'internal_height_mm', 'door_width_mm', 'door_height_mm', 'usable_payload_grams', 'gross_vehicle_weight_grams'] as $column) {
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_{$column}_check CHECK ({$column} IS NULL OR {$column} > 0)");
        }
        DB::statement('ALTER TABLE vehicles ADD CONSTRAINT vehicles_weight_check CHECK (usable_payload_grams IS NULL OR gross_vehicle_weight_grams IS NULL OR usable_payload_grams <= gross_vehicle_weight_grams)');
        DB::statement('ALTER TABLE vehicles ADD CONSTRAINT vehicles_capacity_verified_check CHECK (NOT capacity_verified OR (internal_length_mm IS NOT NULL AND internal_width_mm IS NOT NULL AND internal_height_mm IS NOT NULL AND usable_payload_grams IS NOT NULL))');
        DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_active_capacity_check CHECK (status <> 'active' OR capacity_verified)");
        DB::unprepared('CREATE TRIGGER vehicles_public_id_immutable BEFORE UPDATE ON vehicles FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()');

        Schema::create('vehicle_equipment', function (Blueprint $table): void {
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('equipment_type_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->string('notes', 500)->nullable();
            $table->primary(['vehicle_id', 'equipment_type_id']);
        });
        DB::statement('ALTER TABLE vehicle_equipment ADD CONSTRAINT vehicle_equipment_quantity_check CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_equipment');
        Schema::dropIfExists('vehicles');
    }
};
