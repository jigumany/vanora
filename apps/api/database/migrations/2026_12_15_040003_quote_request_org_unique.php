<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_requests', fn (Blueprint $t) => $t->unique(['provider_organisation_id', 'id'], 'quote_requests_org_id_unique'));
    }

    public function down(): void
    {
        Schema::table('quote_requests', fn (Blueprint $t) => $t->dropUnique('quote_requests_org_id_unique'));
    }
};
