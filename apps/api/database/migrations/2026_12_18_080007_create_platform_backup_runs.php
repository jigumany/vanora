<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_backup_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('run_id', 32)->unique();
            $table->string('status', 16);
            $table->timestampTz('completed_at')->nullable();
            $table->string('failure_category', 48)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_backup_runs');
    }
};
