<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_document_types', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->string('applies_to', 16);
            $table->boolean('is_required')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE compliance_document_types ADD CONSTRAINT compliance_document_types_subject_check CHECK (applies_to IN ('organisation','vehicle','workforce'))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_prevent_compliance_type_code_update() RETURNS trigger AS $$
            BEGIN
                IF NEW.code IS DISTINCT FROM OLD.code THEN RAISE EXCEPTION 'compliance document type code is immutable'; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER compliance_document_type_code_immutable BEFORE UPDATE ON compliance_document_types FOR EACH ROW EXECUTE FUNCTION vanora_prevent_compliance_type_code_update();
            SQL);

        Schema::create('compliance_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_type_id')->constrained('compliance_document_types')->restrictOnDelete();
            $table->string('subject_type', 16);
            $table->boolean('is_required')->default(true);
            $table->timestampsTz();
            $table->unique(['organisation_id', 'document_type_id', 'subject_type']);
            $table->index(['organisation_id', 'subject_type', 'is_required']);
        });
        DB::statement("ALTER TABLE compliance_requirements ADD CONSTRAINT compliance_requirements_subject_check CHECK (subject_type IN ('organisation','vehicle','workforce'))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_validate_compliance_requirement() RETURNS trigger AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM compliance_document_types WHERE id = NEW.document_type_id AND applies_to = NEW.subject_type) THEN
                    RAISE EXCEPTION 'compliance requirement subject does not match document type';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER compliance_requirement_subject BEFORE INSERT OR UPDATE ON compliance_requirements FOR EACH ROW EXECUTE FUNCTION vanora_validate_compliance_requirement();
            SQL);

        Schema::create('compliance_documents', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_type_id')->constrained('compliance_document_types')->restrictOnDelete();
            $table->string('subject_type', 16);
            $table->unsignedBigInteger('subject_id');
            $table->string('storage_key', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 120);
            $table->bigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('status', 16)->default('pending');
            $table->date('expires_on')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->foreignId('superseded_by_id')->nullable()->constrained('compliance_documents')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['organisation_id', 'subject_type', 'subject_id', 'status']);
            $table->index(['status', 'expires_on']);
        });
        DB::statement("ALTER TABLE compliance_documents ADD CONSTRAINT compliance_documents_subject_check CHECK (subject_type IN ('organisation','vehicle','workforce'))");
        DB::statement("ALTER TABLE compliance_documents ADD CONSTRAINT compliance_documents_status_check CHECK (status IN ('pending','verified','rejected','superseded'))");
        DB::statement('ALTER TABLE compliance_documents ADD CONSTRAINT compliance_documents_size_check CHECK (size_bytes > 0)');
        DB::statement('ALTER TABLE compliance_documents ADD CONSTRAINT compliance_documents_sha256_check CHECK (sha256 ~ \'^[0-9a-f]{64}$\')');
        DB::statement("ALTER TABLE compliance_documents ADD CONSTRAINT compliance_documents_filename_check CHECK (original_filename <> '' AND strpos(original_filename, '/') = 0 AND strpos(original_filename, chr(92)) = 0)");
        DB::statement('ALTER TABLE compliance_documents ADD CONSTRAINT compliance_documents_review_check CHECK ((status IN (\'verified\',\'rejected\') AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL) OR (status IN (\'pending\',\'superseded\')))');
        DB::statement("ALTER TABLE compliance_documents ADD CONSTRAINT compliance_documents_supersession_check CHECK ((status = 'superseded') = (superseded_by_id IS NOT NULL) AND (superseded_by_id IS NULL OR superseded_by_id <> id))");
        DB::unprepared('CREATE TRIGGER compliance_documents_public_id_immutable BEFORE UPDATE ON compliance_documents FOR EACH ROW EXECUTE FUNCTION vanora_prevent_public_id_update()');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vanora_validate_compliance_subject() RETURNS trigger AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM compliance_document_types WHERE id = NEW.document_type_id AND applies_to = NEW.subject_type) THEN RAISE EXCEPTION 'document subject does not match document type'; END IF;
                IF NEW.storage_key NOT LIKE NEW.organisation_id::text || '/%' THEN RAISE EXCEPTION 'document storage key is outside its organisation prefix'; END IF;
                IF NEW.subject_type = 'organisation' AND NEW.subject_id <> NEW.organisation_id THEN RAISE EXCEPTION 'foreign organisation subject';
                ELSIF NEW.subject_type = 'vehicle' AND NOT EXISTS (SELECT 1 FROM vehicles WHERE id = NEW.subject_id AND organisation_id = NEW.organisation_id) THEN RAISE EXCEPTION 'foreign vehicle subject';
                ELSIF NEW.subject_type = 'workforce' AND NOT EXISTS (SELECT 1 FROM workforce_profiles WHERE id = NEW.subject_id AND organisation_id = NEW.organisation_id) THEN RAISE EXCEPTION 'foreign workforce subject';
                END IF;
                IF TG_OP = 'UPDATE' AND NEW.status IS DISTINCT FROM OLD.status AND NOT (
                    (OLD.status = 'pending' AND NEW.status IN ('verified','rejected','superseded')) OR
                    (OLD.status IN ('verified','rejected') AND NEW.status = 'superseded')
                ) THEN RAISE EXCEPTION 'invalid compliance document state transition'; END IF;
                IF NEW.status = 'superseded' AND NOT EXISTS (SELECT 1 FROM compliance_documents replacement WHERE replacement.id = NEW.superseded_by_id AND replacement.id <> NEW.id AND replacement.status <> 'superseded' AND replacement.organisation_id = NEW.organisation_id AND replacement.document_type_id = NEW.document_type_id AND replacement.subject_type = NEW.subject_type AND replacement.subject_id = NEW.subject_id) THEN
                    RAISE EXCEPTION 'replacement document must have matching tenant, type and subject';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER compliance_document_subject_owner BEFORE INSERT OR UPDATE ON compliance_documents FOR EACH ROW EXECUTE FUNCTION vanora_validate_compliance_subject();
            SQL);

        Schema::create('compliance_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('compliance_document_id')->constrained()->restrictOnDelete();
            $table->date('remind_on');
            $table->date('expires_on');
            $table->string('reminder_type', 16);
            $table->timestampTz('created_at');
            $table->unique(['compliance_document_id', 'expires_on', 'reminder_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_reminders');
        Schema::dropIfExists('compliance_documents');
        Schema::dropIfExists('compliance_requirements');
        Schema::dropIfExists('compliance_document_types');
        DB::statement('DROP FUNCTION IF EXISTS vanora_validate_compliance_requirement()');
        DB::statement('DROP FUNCTION IF EXISTS vanora_prevent_compliance_type_code_update()');
        DB::statement('DROP FUNCTION IF EXISTS vanora_validate_compliance_subject()');
    }
};
