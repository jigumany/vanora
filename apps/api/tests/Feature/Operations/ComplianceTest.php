<?php

use App\Domains\Eligibility\CheckDocuments;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Security\Jobs\ScanStoredMedia;
use App\Domains\Security\MalwareScanner;
use App\Models\AccessRole;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\ComplianceDocumentTypeSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class, ComplianceDocumentTypeSeeder::class]);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Compliance A', 'slug' => 'compliance-a', 'type' => 'transport_company'], null);
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web');
    $this->base = '/api/v1/organisations/'.$this->organisation->public_id;
    Storage::fake('compliance');
});

function complianceTypeId(string $code): string
{
    return (string) DB::table('compliance_document_types')->where('code', $code)->value('public_id');
}

it('configures tenant document requirements and applies verified expiry to eligibility', function (): void {
    $type = complianceTypeId('operator-insurance');
    $this->putJson($this->base.'/compliance-requirements', ['requirements' => [['document_type_id' => $type, 'subject_type' => 'vehicle', 'is_required' => true]]])->assertUnprocessable();
    $this->putJson($this->base.'/compliance-requirements', ['requirements' => [['document_type_id' => $type, 'subject_type' => 'organisation', 'is_required' => true]]])->assertOk();
    $this->assertDatabaseHas('audit_events', ['organisation_id' => $this->organisation->getKey(), 'action' => 'compliance-requirements.changed']);

    $file = UploadedFile::fake()->create('policy.pdf', 32, 'application/pdf');
    $uploaded = $this->post($this->base.'/compliance-documents', ['document_type_id' => $type, 'subject_type' => 'organisation', 'subject_id' => $this->organisation->public_id, 'issued_on' => now()->subYear()->toDateString(), 'expires_on' => now()->addDays(20)->toDateString(), 'file' => $file])->assertCreated();
    $document = $uploaded->json('data.id');
    expect(app(CheckDocuments::class)->reasons($this->organisation->getKey(), 'organisation', $this->organisation->getKey()))->toBe(['DOCUMENT_REQUIRED']);
    (new ScanStoredMedia('compliance_document', $document))->handle(app(MalwareScanner::class));
    $this->postJson($this->base.'/compliance-documents/'.$document.'/review', ['decision' => 'verified'])->assertOk();
    expect(app(CheckDocuments::class)->reasons($this->organisation->getKey(), 'organisation', $this->organisation->getKey()))->toBe([]);
    $this->get($this->base.'/compliance-documents/'.$document.'/download')->assertOk();

    $this->patchJson($this->base.'/compliance-requirements', [])->assertMethodNotAllowed();
    DB::table('compliance_documents')->where('public_id', $document)->update(['expires_on' => now()->subDay()->toDateString()]);
    expect(app(CheckDocuments::class)->reasons($this->organisation->getKey(), 'organisation', $this->organisation->getKey()))->toBe(['DOCUMENT_EXPIRED']);
});

it('keeps private downloads separate from metadata permission', function (): void {
    $type = complianceTypeId('operator-insurance');
    $file = UploadedFile::fake()->create('policy.pdf', 16, 'application/pdf');
    $document = $this->post($this->base.'/compliance-documents', ['document_type_id' => $type, 'subject_type' => 'organisation', 'subject_id' => $this->organisation->public_id, 'issued_on' => now()->subYear()->toDateString(), 'file' => $file])->assertCreated()->json('data.id');
    $membership = $this->organisation->memberships()->where('user_id', $this->owner->getKey())->firstOrFail();
    $membership->role->permissions()->detach(Permission::query()->where('key', 'organisation.compliance.download')->value('id'));
    $this->getJson($this->base.'/compliance-documents')->assertOk();
    $this->get($this->base.'/compliance-documents/'.$document.'/download')->assertForbidden();
});

it('returns public replacement identifiers and atomically supersedes a compliance document', function (): void {
    $type = complianceTypeId('operator-insurance');
    $file = UploadedFile::fake()->create('policy.pdf', 16, 'application/pdf');
    $document = $this->post($this->base.'/compliance-documents', ['document_type_id' => $type, 'subject_type' => 'organisation', 'subject_id' => $this->organisation->public_id, 'issued_on' => now()->subYear()->toDateString(), 'file' => $file])->assertCreated()->json('data.id');
    $this->getJson($this->base.'/compliance-documents')->assertOk()->assertJsonPath('data.0.document_type_id', $type)->assertJsonPath('data.0.subject_id', $this->organisation->public_id)->assertJsonPath('data.0.issued_on', now()->subYear()->toDateString());

    $replacement = UploadedFile::fake()->create('replacement.pdf', 20, 'application/pdf');
    $newId = $this->put($this->base.'/compliance-documents/'.$document, ['document_type_id' => $type, 'subject_type' => 'organisation', 'subject_id' => $this->organisation->public_id, 'issued_on' => now()->toDateString(), 'expires_on' => now()->addYear()->toDateString(), 'file' => $replacement])->assertCreated()->json('data.id');
    expect(DB::table('compliance_documents')->where('public_id', $document)->value('status'))->toBe('superseded')
        ->and(DB::table('compliance_documents')->where('public_id', $newId)->value('status'))->toBe('pending')
        ->and(DB::table('compliance_documents')->where('public_id', $document)->value('superseded_by_id'))
        ->toBe(DB::table('compliance_documents')->where('public_id', $newId)->value('id'));
});

it('keeps disabled catalogue requirements effective until an organisation removes them', function (): void {
    $type = complianceTypeId('operator-insurance');
    $typeId = DB::table('compliance_document_types')->where('public_id', $type)->value('id');
    DB::table('compliance_requirements')->insert(['organisation_id' => $this->organisation->getKey(), 'document_type_id' => $typeId, 'subject_type' => 'organisation', 'is_required' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('compliance_document_types')->where('id', $typeId)->update(['is_active' => false]);

    expect(app(CheckDocuments::class)->reasons($this->organisation->getKey(), 'organisation', $this->organisation->getKey()))->toBe(['DOCUMENT_REQUIRED']);
    $this->getJson($this->base.'/compliance-document-types')->assertOk()->assertJsonFragment(['id' => $type, 'is_active' => false]);
    $this->putJson($this->base.'/compliance-requirements', ['requirements' => [['document_type_id' => $type, 'subject_type' => 'organisation', 'is_required' => true]]])->assertOk();
});

it('limits global compliance category configuration to MFA guarded compliance officers', function (): void {
    $this->getJson('/api/v1/platform/compliance-document-types')->assertForbidden();
    $officer = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $officer->platformRoles()->attach(AccessRole::query()->where('key', 'platform.compliance_officer')->value('id'));
    $this->app['auth']->forgetGuards();
    $this->actingAs($officer, 'web');
    $created = $this->postJson('/api/v1/platform/compliance-document-types', ['code' => 'training-evidence', 'name' => 'Training evidence', 'applies_to' => 'workforce'])->assertCreated();
    $id = $created->json('data.id');
    $this->patchJson('/api/v1/platform/compliance-document-types/'.$id, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->assertDatabaseHas('audit_events', ['action' => 'compliance-document-type.created', 'subject_id' => $id]);
});

it('queues each expiry milestone once through the transactional outbox', function (): void {
    $type = complianceTypeId('operator-insurance');
    DB::table('compliance_requirements')->insert(['organisation_id' => $this->organisation->getKey(), 'document_type_id' => DB::table('compliance_document_types')->where('code', 'operator-insurance')->value('id'), 'subject_type' => 'organisation', 'is_required' => true, 'created_at' => now(), 'updated_at' => now()]);
    $id = (string) Str::ulid();
    $key = $this->organisation->getKey().'/'.$id;
    Storage::disk('compliance')->put($key, 'pdf');
    DB::table('compliance_documents')->insert(['public_id' => $id, 'organisation_id' => $this->organisation->getKey(), 'document_type_id' => DB::table('compliance_document_types')->where('public_id', $type)->value('id'), 'subject_type' => 'organisation', 'subject_id' => $this->organisation->getKey(), 'storage_key' => $key, 'original_filename' => 'policy.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 3, 'sha256' => hash('sha256', 'pdf'), 'status' => 'verified', 'reviewed_by' => $this->owner->getKey(), 'reviewed_at' => now(), 'expires_on' => now()->addDays(20)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
    $this->artisan('vanora:compliance-reminders')->assertSuccessful();
    $this->artisan('vanora:compliance-reminders')->assertSuccessful();
    expect(DB::table('compliance_reminders')->where('compliance_document_id', DB::table('compliance_documents')->where('public_id', $id)->value('id'))->count())->toBe(1)
        ->and(DB::table('outbox_events')->where('event_type', 'compliance.document.expiry-reminder.v1')->count())->toBe(1);
});
