<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_contact_enquiries', function (Blueprint $table): void {
            $table->string('email', 254)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('public_contact_enquiries', function (Blueprint $table): void {
            $table->string('email', 254)->nullable(false)->change();
        });
    }
};
