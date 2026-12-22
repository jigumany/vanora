<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisation_website_domains', function (Blueprint $table): void {
            $table->boolean('is_primary')->default(false);
        });
        DB::statement('CREATE UNIQUE INDEX organisation_website_domains_one_primary ON organisation_website_domains (organisation_id) WHERE is_primary = true');
        Schema::create('website_domain_release_holds', function (Blueprint $table): void {
            $table->string('hostname', 253)->primary();
            $table->timestampTz('released_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_domain_release_holds');
        DB::statement('DROP INDEX IF EXISTS organisation_website_domains_one_primary');
        Schema::table('organisation_website_domains', fn (Blueprint $table) => $table->dropColumn('is_primary'));
    }
};
