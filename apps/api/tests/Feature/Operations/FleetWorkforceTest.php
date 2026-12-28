<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Security\Jobs\ScanStoredMedia;
use App\Domains\Security\MalwareScanner;
use App\Models\EquipmentType;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\TestMalwareScanner;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class]);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Fleet A', 'slug' => 'fleet-a', 'type' => 'transport_company'], null);
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web');
    $this->base = '/api/v1/organisations/'.$this->organisation->public_id;
});

it('requires measured capacity before activation and preserves explicit lifecycle history', function (): void {
    $type = VehicleType::query()->firstOrFail();
    $created = $this->postJson($this->base.'/vehicles', ['registration_number' => ' ab12 cde ', 'vehicle_type_id' => $type->public_id])->assertCreated()->assertJsonPath('data.registration_number', 'AB12CDE');
    $id = $created->json('data.id');
    $this->postJson($this->base.'/vehicles/'.$id.'/activate')->assertUnprocessable();
    $this->patchJson($this->base.'/vehicles/'.$id, ['status' => 'active', 'capacity_verified' => true])->assertUnprocessable();
    $this->patchJson($this->base.'/vehicles/'.$id, ['status' => 'active', 'capacity_verified' => true, 'internal_length_mm' => 3000, 'internal_width_mm' => 1600, 'internal_height_mm' => 1500, 'usable_payload_grams' => 1000000])->assertOk()->assertJsonPath('data.status', 'active');
    $this->putJson($this->base.'/vehicles/'.$id.'/equipment', ['equipment' => [['id' => EquipmentType::query()->firstOrFail()->public_id, 'quantity' => 2]]])->assertOk();
    $start = now()->addDays(3)->toIso8601String();
    $end = now()->addDays(3)->addHours(2)->toIso8601String();
    $this->postJson($this->base.'/vehicles/'.$id.'/maintenance', ['reason' => 'Scheduled inspection', 'starts_at' => $start, 'ends_at' => $end])->assertOk()->assertJsonPath('data.status', 'maintenance');
    expect(DB::table('availability_exceptions')->where('organisation_id', $this->organisation->getKey())->where('resource_type', 'vehicle')->where('kind', 'unavailable')->count())->toBe(1);
    $this->postJson($this->base.'/vehicles/'.$id.'/retire')->assertOk();
    $this->postJson($this->base.'/vehicles/'.$id.'/activate')->assertConflict();
});

it('binds drivers to active tenant memberships and restricts authorisations to tenant vehicles', function (): void {
    $vehicleType = VehicleType::query()->firstOrFail();
    $vehicle = $this->postJson($this->base.'/vehicles', ['registration_number' => 'DEMO123', 'vehicle_type_id' => $vehicleType->public_id])->assertCreated()->json('data.id');
    $this->patchJson($this->base.'/vehicles/'.$vehicle, ['status' => 'active', 'capacity_verified' => true, 'internal_length_mm' => 3000, 'internal_width_mm' => 1600, 'internal_height_mm' => 1500, 'usable_payload_grams' => 1000000])->assertOk();
    $membership = $this->organisation->memberships()->where('user_id', $this->owner->getKey())->firstOrFail();
    $driver = $this->postJson($this->base.'/workforce', ['membership_id' => $membership->public_id, 'can_drive' => true, 'can_load' => true])->assertCreated()->json('data.id');
    $this->patchJson($this->base.'/workforce/'.$driver, ['status' => 'active', 'driving_status' => 'verified', 'licence_categories' => 'B', 'licence_expires_on' => now()->addYear()->toDateString()])->assertOk();
    $this->putJson($this->base.'/workforce/'.$driver.'/vehicles', ['vehicles' => [['id' => $vehicle, 'effective_on' => now()->toDateString(), 'expires_on' => now()->addYear()->toDateString()]]])->assertOk()->assertJsonPath('vehicle_ids.0', $vehicle);
    $this->getJson($this->base.'/workforce/'.$driver.'/vehicles')->assertOk()->assertJsonPath('data.0.id', $vehicle);
    $this->assertDatabaseHas('audit_events', ['organisation_id' => $this->organisation->getKey(), 'action' => 'driver-vehicle-authorisations.changed']);
});

it('rejects foreign tenant fleet resources without mutating them', function (): void {
    $ownerB = User::factory()->create();
    $organisationB = app(RegisterOrganisation::class)->handle($ownerB, ['name' => 'Fleet B', 'slug' => 'fleet-b', 'type' => 'transport_company'], null);
    $this->actingAs($ownerB, 'web');
    $foreign = $this->postJson('/api/v1/organisations/'.$organisationB->public_id.'/vehicles', ['registration_number' => 'FOREIGN1', 'vehicle_type_id' => VehicleType::query()->firstOrFail()->public_id])->assertCreated()->json('data.id');
    $this->actingAs($this->owner, 'web');
    $this->patchJson($this->base.'/vehicles/'.$foreign, ['registration_number' => 'MUTATED1'])->assertNotFound();
    $this->getJson($this->base.'/vehicles/'.$foreign)->assertNotFound();
    expect(DB::table('vehicles')->where('public_id', $foreign)->value('registration_number'))->toBe('FOREIGN1');
});

it('scopes vehicle reads to the requested organisation when one user belongs to both tenants', function (): void {
    $vehicleType = VehicleType::query()->firstOrFail();
    $vehicle = $this->postJson($this->base.'/vehicles', [
        'registration_number' => 'SHARED01',
        'vehicle_type_id' => $vehicleType->public_id,
    ])->assertCreated()->json('data.id');
    $organisationB = app(RegisterOrganisation::class)->handle($this->owner, [
        'name' => 'Second Fleet', 'slug' => 'second-fleet', 'type' => 'transport_company',
    ], null);

    $this->getJson('/api/v1/organisations/'.$organisationB->public_id.'/vehicles/'.$vehicle)->assertNotFound();
});

it('quarantines and scans private vehicle images and scopes every image request to the active tenant', function (): void {
    $this->seed(OperationalCatalogueSeeder::class);
    Queue::fake();
    Storage::fake('private');
    $this->app->instance(MalwareScanner::class, new TestMalwareScanner);
    $vehicle = $this->postJson($this->base.'/vehicles', ['registration_number' => 'PHOTO01',
        'vehicle_type_id' => VehicleType::query()->firstOrFail()->public_id])->assertCreated()->json('data.id');
    $uploaded = $this->post($this->base.'/vehicles/'.$vehicle.'/images', [
        'image' => UploadedFile::fake()->image('van.png', 640, 480),
    ])->assertAccepted()->assertJsonPath('data.scanner_status', 'pending');
    $mediaId = $uploaded->json('data.id');
    $this->get($this->base.'/vehicles/'.$vehicle.'/images/'.$mediaId)->assertNotFound();
    (new ScanStoredMedia('vehicle_image', $mediaId))->handle(app(MalwareScanner::class));
    $this->get($this->base.'/vehicles/'.$vehicle.'/images/'.$mediaId)->assertOk()
        ->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'no-store, private');

    $membership = $this->organisation->memberships()->where('user_id', $this->owner->getKey())->firstOrFail();
    $driver = $this->postJson($this->base.'/workforce', ['membership_id' => $membership->public_id,
        'can_drive' => true, 'can_load' => true])->assertCreated()->json('data.id');
    $driverMedia = $this->post($this->base.'/workforce/'.$driver.'/images', [
        'image' => UploadedFile::fake()->image('driver.png', 320, 240),
    ])->assertAccepted()->json('data.id');
    (new ScanStoredMedia('workforce_image', $driverMedia))->handle(app(MalwareScanner::class));
    $this->get($this->base.'/workforce/'.$driver.'/images/'.$driverMedia)->assertOk()
        ->assertHeader('Content-Type', 'image/webp');

    $malwareBytes = 'VANORA-TEST-MALWARE-SIGNATURE';
    $malwareKey = 'quarantine/'.$this->organisation->getKey().'/eicar.upload';
    Storage::disk('private')->put($malwareKey, $malwareBytes);
    Storage::disk('private')->assertExists($malwareKey);
    $infectedId = (string) Str::ulid();
    DB::table('vehicle_media')->insert([
        'public_id' => $infectedId, 'organisation_id' => $this->organisation->getKey(),
        'resource_id' => Vehicle::query()->where('public_id', $vehicle)->value('id'),
        'disk' => 'private', 'storage_key' => $malwareKey, 'scanner_status' => 'pending', 'mime_type' => 'image/jpeg',
        'size_bytes' => strlen($malwareBytes), 'width_px' => 32, 'height_px' => 32,
        'content_sha256' => hash('sha256', $malwareBytes), 'created_at' => now(), 'updated_at' => now(),
    ]);
    (new ScanStoredMedia('vehicle_image', $infectedId))->handle(app(MalwareScanner::class));
    expect(DB::table('vehicle_media')->where('public_id', $infectedId)->value('scanner_status'))->toBe('infected');
    Storage::disk('private')->assertMissing($malwareKey);

    $otherOwner = User::factory()->create();
    $otherOrg = app(RegisterOrganisation::class)->handle($otherOwner, ['name' => 'Other fleet', 'slug' => 'other-fleet-photo', 'type' => 'transport_company'], null);
    $this->actingAs($otherOwner, 'web')->get('/api/v1/organisations/'.$otherOrg->public_id.'/vehicles/'.$vehicle.'/images/'.$mediaId)->assertNotFound();
    $this->actingAs($this->owner, 'web')->delete($this->base.'/vehicles/'.$vehicle.'/images/'.$mediaId)->assertOk();
    expect(DB::table('vehicle_media')->where('public_id', $mediaId)->exists())->toBeFalse();
});
