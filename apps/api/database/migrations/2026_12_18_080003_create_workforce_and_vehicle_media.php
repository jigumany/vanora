<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([['workforce_profile_media', 'workforce_profiles'], ['vehicle_media', 'vehicles']] as [$tableName, $parent]) {
            Schema::create($tableName, function (Blueprint $table) use ($parent, $tableName): void {
                $table->id();
                $table->ulid('public_id')->unique();
                $table->unsignedBigInteger('organisation_id');
                $table->unsignedBigInteger('resource_id');
                $table->string('disk', 64)->default('private');
                $table->string('storage_key', 500);
                $table->string('scanner_status', 24)->default('pending');
                $table->string('mime_type', 64);
                $table->unsignedBigInteger('size_bytes');
                $table->unsignedInteger('width_px');
                $table->unsignedInteger('height_px');
                $table->char('content_sha256', 64);
                $table->timestampsTz();
                $table->unique(['organisation_id', 'id']);
                $table->unique(['organisation_id', 'resource_id', 'content_sha256'], $tableName.'_resource_sha_unique');
                $table->index(['organisation_id', 'resource_id', 'scanner_status']);
                $table->foreign('organisation_id')->references('id')->on('organisations')->cascadeOnDelete();
                $table->foreign(['organisation_id', 'resource_id'], $tableName.'_tenant_resource_fk')
                    ->references(['organisation_id', 'id'])->on($parent)->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_media');
        Schema::dropIfExists('workforce_profile_media');
    }
};
