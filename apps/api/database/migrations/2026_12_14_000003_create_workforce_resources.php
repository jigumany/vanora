<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisation_memberships', function (Blueprint $table): void {
            $table->unique(['organisation_id', 'id'], 'organisation_memberships_tenant_id_unique');
        });
        Schema::create('workforce_profiles', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('membership_id');
            $table->foreignId('depot_id')->nullable();
            $table->string('reference', 64)->nullable();
            $table->boolean('can_drive')->default(false);
            $table->boolean('can_load')->default(false);
            $table->string('status', 16)->default('draft');
            $table->string('driving_status', 16)->default('unverified');
            $table->string('licence_categories', 100)->nullable();
            $table->date('licence_expires_on')->nullable();
            $table->foreignId('default_vehicle_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'id']);
            $table->unique(['organisation_id', 'membership_id']);
            $table->foreign(['organisation_id', 'membership_id'])->references(['organisation_id', 'id'])->on('organisation_memberships')->restrictOnDelete();
            $table->foreign(['organisation_id', 'depot_id'])->references(['organisation_id', 'id'])->on('depots')->restrictOnDelete();
            $table->foreign(['organisation_id', 'default_vehicle_id'])->references(['organisation_id', 'id'])->on('vehicles')->restrictOnDelete();
            $table->index(['organisation_id', 'status', 'can_drive']);
        });
        DB::statement("ALTER TABLE workforce_profiles ADD CONSTRAINT workforce_status_check CHECK (status IN ('draft','active','suspended','inactive'))");
        DB::statement("ALTER TABLE workforce_profiles ADD CONSTRAINT workforce_driving_status_check CHECK (driving_status IN ('unverified','verified','suspended'))");
        DB::statement('ALTER TABLE workforce_profiles ADD CONSTRAINT workforce_capabilities_check CHECK (can_drive OR can_load)');
        DB::unprepared('CREATE TRIGGER workforce_profiles_public_id_immutable BEFORE UPDATE ON workforce_profiles FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()');

        Schema::create('driver_vehicle_authorisations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('workforce_profile_id');
            $table->foreignId('vehicle_id');
            $table->string('status', 16)->default('active');
            $table->date('effective_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->foreignId('authorised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'workforce_profile_id', 'vehicle_id'], 'dva_org_profile_vehicle_unique');
            $table->foreign(['organisation_id', 'workforce_profile_id'], 'dva_org_profile_fk')->references(['organisation_id', 'id'])->on('workforce_profiles')->restrictOnDelete();
            $table->foreign(['organisation_id', 'vehicle_id'], 'dva_org_vehicle_fk')->references(['organisation_id', 'id'])->on('vehicles')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE driver_vehicle_authorisations ADD CONSTRAINT driver_vehicle_status_check CHECK (status IN ('active','revoked'))");
        DB::statement('ALTER TABLE driver_vehicle_authorisations ADD CONSTRAINT driver_vehicle_period_check CHECK (expires_on IS NULL OR effective_on IS NULL OR expires_on >= effective_on)');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_check_driver_vehicle_authorisation() RETURNS trigger AS $$
            BEGIN
                IF NEW.status = 'active' AND NOT EXISTS (
                    SELECT 1 FROM workforce_profiles w JOIN organisation_memberships m ON m.id = w.membership_id AND m.organisation_id = w.organisation_id
                    JOIN users u ON u.id = m.user_id JOIN vehicles v ON v.id = NEW.vehicle_id AND v.organisation_id = NEW.organisation_id
                    WHERE w.id = NEW.workforce_profile_id AND w.organisation_id = NEW.organisation_id
                      AND w.can_drive AND w.status = 'active' AND w.driving_status = 'verified' AND m.status = 'active' AND u.status = 'active' AND v.status = 'active'
                ) THEN RAISE EXCEPTION 'driver and vehicle must be active and driver verified'; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER driver_vehicle_authorisation_eligibility BEFORE INSERT OR UPDATE ON driver_vehicle_authorisations
            FOR EACH ROW EXECUTE FUNCTION vanora_check_driver_vehicle_authorisation();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS driver_vehicle_authorisation_eligibility ON driver_vehicle_authorisations');
        DB::statement('DROP FUNCTION IF EXISTS vanora_check_driver_vehicle_authorisation()');
        Schema::dropIfExists('driver_vehicle_authorisations');
        Schema::dropIfExists('workforce_profiles');
        Schema::table('organisation_memberships', function (Blueprint $table): void {
            $table->dropUnique('organisation_memberships_tenant_id_unique');
        });
    }
};
