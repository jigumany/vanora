<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_route_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('provider_organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('quote_request_id');
            $table->string('route_kind', 32);
            $table->char('input_hash', 64);
            // Address endpoints contain personal data; the model encrypts both columns at rest.
            $table->text('origin');
            $table->text('destination');
            $table->string('provider', 32);
            $table->string('source', 32);
            $table->string('status', 24);
            $table->unsignedBigInteger('distance_metres')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->jsonb('assumptions')->default('{}');
            $table->string('provider_reference', 160)->nullable();
            $table->timestampTz('calculated_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
            $table->unique(['provider_organisation_id', 'id']);
            $table->unique(['provider_organisation_id', 'quote_request_id', 'route_kind', 'input_hash'], 'quote_route_input_unique');
            $table->foreign(['provider_organisation_id', 'quote_request_id'])->references(['provider_organisation_id', 'id'])->on('quote_requests')->restrictOnDelete();
            $table->index(['provider_organisation_id', 'quote_request_id', 'status', 'expires_at'], 'quote_route_freshness_idx');
        });
        DB::statement("ALTER TABLE quote_route_snapshots ADD CONSTRAINT quote_route_kind_check CHECK (route_kind IN ('loaded_journey','depot_to_collection','return_to_depot'))");
        DB::statement("ALTER TABLE quote_route_snapshots ADD CONSTRAINT quote_route_source_check CHECK (source IN ('live_provider','deterministic_fixture','manual_operator'))");
        DB::statement("ALTER TABLE quote_route_snapshots ADD CONSTRAINT quote_route_status_check CHECK (status IN ('calculated','manual_verified','manual_review_required','failed'))");
        DB::statement('ALTER TABLE quote_route_snapshots ADD CONSTRAINT quote_route_distance_check CHECK (distance_metres IS NULL OR distance_metres > 0)');
        DB::statement('ALTER TABLE quote_route_snapshots ADD CONSTRAINT quote_route_duration_check CHECK (duration_seconds IS NULL OR duration_seconds > 0)');
        DB::unprepared('CREATE TRIGGER quote_route_snapshots_public_id_immutable BEFORE UPDATE ON quote_route_snapshots FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_quote_route_snapshot_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'route snapshots are immutable';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER quote_route_snapshots_immutable
                BEFORE UPDATE OR DELETE ON quote_route_snapshots
                FOR EACH ROW EXECUTE FUNCTION vanora_quote_route_snapshot_immutable();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS quote_route_snapshots_immutable ON quote_route_snapshots; DROP FUNCTION IF EXISTS vanora_quote_route_snapshot_immutable();');
        Schema::dropIfExists('quote_route_snapshots');
    }
};
