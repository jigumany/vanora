<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_request_items', function (Blueprint $t) {
            $t->index(['quote_request_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('quote_request_items', fn (Blueprint $t) => $t->dropIndex(['quote_request_items_quote_request_id_id_index']));
    }
};
