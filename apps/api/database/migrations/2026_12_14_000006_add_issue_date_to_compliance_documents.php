<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compliance_documents', function (Blueprint $table): void {
            $table->date('issued_on')->nullable();
        });
        DB::statement('ALTER TABLE compliance_documents ADD CONSTRAINT compliance_documents_issue_expiry_check CHECK (issued_on IS NULL OR expires_on IS NULL OR issued_on <= expires_on)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE compliance_documents DROP CONSTRAINT IF EXISTS compliance_documents_issue_expiry_check');
        Schema::table('compliance_documents', function (Blueprint $table): void {
            $table->dropColumn('issued_on');
        });
    }
};
