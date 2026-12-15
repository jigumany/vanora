<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_areas', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('depot_id')->nullable();
            $table->string('name', 120);
            $table->string('coverage_type', 16);
            $table->string('purpose', 16);
            $table->integer('radius_metres')->nullable();
            $table->string('postcode_pattern', 12)->nullable();
            $table->geometry('polygon', subtype: 'polygon', srid: 4326)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['organisation_id', 'id']);
            $table->foreign(['organisation_id', 'depot_id'])->references(['organisation_id', 'id'])->on('depots')->restrictOnDelete();
            $table->index(['organisation_id', 'is_active', 'purpose']);
        });
        DB::statement("ALTER TABLE service_areas ADD CONSTRAINT service_areas_type_check CHECK (coverage_type IN ('radius','postcode','polygon'))");
        DB::statement("ALTER TABLE service_areas ADD CONSTRAINT service_areas_purpose_check CHECK (purpose IN ('collection','delivery','both'))");
        DB::statement("ALTER TABLE service_areas ADD CONSTRAINT service_areas_shape_check CHECK ((coverage_type = 'radius' AND depot_id IS NOT NULL AND radius_metres > 0 AND postcode_pattern IS NULL AND polygon IS NULL) OR (coverage_type = 'postcode' AND depot_id IS NULL AND radius_metres IS NULL AND postcode_pattern IS NOT NULL AND polygon IS NULL) OR (coverage_type = 'polygon' AND depot_id IS NULL AND radius_metres IS NULL AND postcode_pattern IS NULL AND polygon IS NOT NULL AND ST_IsValid(polygon) AND ST_XMin(ST_Envelope(polygon)) >= -180 AND ST_XMax(ST_Envelope(polygon)) <= 180 AND ST_YMin(ST_Envelope(polygon)) >= -90 AND ST_YMax(ST_Envelope(polygon)) <= 90))");
        DB::statement('CREATE INDEX service_areas_polygon_gist ON service_areas USING GIST (polygon)');
        DB::unprepared('CREATE TRIGGER service_areas_public_id_immutable BEFORE UPDATE ON service_areas FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()');
    }

    public function down(): void
    {
        Schema::dropIfExists('service_areas');
    }
};
