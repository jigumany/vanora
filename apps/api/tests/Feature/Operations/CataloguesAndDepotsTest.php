<?php

use App\Domains\Geography\PostcodeGeocoder;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Models\AccessRole;
use App\Models\Depot;
use App\Models\EquipmentType;
use App\Models\OrganisationMembership;
use App\Models\OrganisationService;
use App\Models\TransportService;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class]);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Operations A', 'slug' => 'operations-a', 'type' => 'transport_company'], null);
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web');
    $this->prefix = '/api/v1/organisations/'.$this->organisation->public_id;
    $this->depotData = ['name' => 'Preston base', 'address_line_1' => '1 Example Street', 'city' => 'Preston', 'postcode' => 'pr11aa', 'longitude' => -2.703, 'latitude' => 53.763];
});

it('seeds configurable catalogues idempotently without overwriting operator changes', function (): void {
    $service = TransportService::query()->firstOrFail();
    $service->update(['name' => 'Configured name', 'is_active' => false]);
    $this->seed(OperationalCatalogueSeeder::class);
    $serviceCodes = ['man-with-a-van', 'single-item-delivery', 'furniture-delivery', 'appliance-delivery', 'multi-item-delivery',
        'small-house-removals', 'flat-removals', 'student-removals', 'marketplace-collection', 'store-collection',
        'office-relocations', 'same-day-delivery', 'business-delivery', 'small-part-load-removals'];
    expect(TransportService::query()->whereIn('code', $serviceCodes)->count())->toBe(14)
        ->and(VehicleType::query()->whereIn('code', ['small-van', 'medium-van', 'large-van', 'extra-large-van', 'luton-van', 'luton-tail-lift'])->count())->toBe(6)
        ->and(EquipmentType::query()->whereIn('code', ['tail-lift', 'loading-ramp', 'furniture-blankets', 'securing-straps', 'sack-trolley', 'furniture-dolly', 'pallet-truck', 'protective-packaging'])->count())->toBe(8);
    expect($service->refresh()->name)->toBe('Configured name')->and($service->is_active)->toBeFalse();
    $this->getJson('/api/v1/catalogues/vehicle-types')->assertOk()->assertJsonPath('data.0.defaults_are_estimates', true);
});

it('separates platform catalogue management from organisation credentials', function (): void {
    $this->owner->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->postJson('/api/v1/platform/services', ['code' => 'unauthorised', 'name' => 'Unauthorised'])->assertForbidden();
    $admin = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $admin->platformRoles()->attach(AccessRole::query()->where('key', 'platform.operations_administrator')->value('id'));
    $this->app['auth']->forgetGuards();
    $this->actingAs($admin, 'web');
    $created = $this->postJson('/api/v1/platform/services', ['code' => 'special-transport', 'name' => 'Special transport'])->assertCreated();
    $id = $created->json('data.id');
    $this->patchJson("/api/v1/platform/services/$id", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->patchJson("/api/v1/platform/services/$id", ['code' => 'renamed'])->assertUnprocessable();
    $this->postJson('/api/v1/platform/vehicle-types', ['code' => 'custom', 'name' => 'Custom', 'internal_length_mm' => -1])->assertUnprocessable();
    $this->postJson('/api/v1/platform/vehicle-types', ['code' => 'custom', 'name' => 'Custom', 'indicative_payload_grams' => 900000])->assertCreated()->assertJsonPath('data.defaults_are_estimates', true);
    $this->assertDatabaseHas('audit_events', ['action' => 'transport-service.configured', 'subject_id' => $id]);
});

it('protects catalogue identifiers and measurements at the database boundary', function (): void {
    $service = TransportService::query()->firstOrFail();
    expect(fn () => DB::transaction(fn () => DB::table('transport_services')->where('id', $service->getKey())->update(['code' => 'changed'])))->toThrow(QueryException::class);
    $type = VehicleType::query()->firstOrFail();
    expect(fn () => DB::transaction(fn () => DB::table('vehicle_types')->where('id', $type->getKey())->update(['internal_width_mm' => 0])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('vehicle_types')->where('id', $type->getKey())->update(['defaults_are_estimates' => false])))->toThrow(QueryException::class);
});

it('configures tenant services with exact options, vehicle types and atomic audit', function (): void {
    $service = TransportService::query()->firstOrFail();
    $type = VehicleType::query()->firstOrFail();
    $created = $this->postJson($this->prefix.'/services', ['service_id' => $service->public_id, 'vehicle_type_ids' => [$type->public_id], 'minimum_notice_minutes' => 60])->assertCreated()
        ->assertJsonPath('data.minimum_crew_size', 1)->assertJsonPath('data.effective_enabled', true)->assertJsonPath('data.vehicle_types.0.id', $type->public_id);
    $id = $created->json('data.id');
    $this->postJson($this->prefix.'/services', ['service_id' => $service->public_id])->assertConflict();
    $this->patchJson($this->prefix.'/services/'.$id, ['minimum_crew_size' => 0])->assertUnprocessable();
    $this->patchJson($this->prefix.'/services/'.$id, ['minimum_notice_minutes' => 3000, 'maximum_advance_days' => 1])->assertUnprocessable();
    $this->patchJson($this->prefix.'/services/'.$id, ['is_enabled' => false])->assertOk()->assertJsonPath('data.effective_enabled', false);
    $this->assertDatabaseHas('audit_events', ['organisation_id' => $this->organisation->getKey(), 'subject_id' => $id, 'action' => 'organisation-service.configured']);
});

it('preserves disabled service history without allowing inactive catalogue entries to be newly enabled', function (): void {
    $service = TransportService::query()->firstOrFail();
    $id = $this->postJson($this->prefix.'/services', ['service_id' => $service->public_id])->assertCreated()->json('data.id');
    $service->update(['is_active' => false]);
    $this->getJson($this->prefix.'/services/'.$id)->assertOk()->assertJsonPath('data.is_enabled', true)->assertJsonPath('data.effective_enabled', false);
    $this->patchJson($this->prefix.'/services/'.$id, ['is_enabled' => false])->assertOk();
    $this->patchJson($this->prefix.'/services/'.$id, ['is_enabled' => true])->assertUnprocessable();
    $other = TransportService::query()->whereKeyNot($service->getKey())->firstOrFail();
    $other->update(['is_active' => false]);
    $this->postJson($this->prefix.'/services', ['service_id' => $other->public_id])->assertUnprocessable();
});

it('rolls back service and audit writes when a vehicle association is invalid', function (): void {
    $before = DB::table('audit_events')->count();
    $service = TransportService::query()->firstOrFail();
    $this->postJson($this->prefix.'/services', ['service_id' => $service->public_id, 'vehicle_type_ids' => [(string) Str::ulid()]])->assertUnprocessable();
    expect(OrganisationService::query()->count())->toBe(0)->and(DB::table('audit_events')->count())->toBe($before);
});

it('stores depot coordinates as a real indexed WGS84 point and returns normalized UK fields', function (): void {
    $created = $this->postJson($this->prefix.'/depots', $this->depotData)->assertCreated()->assertJsonPath('data.postcode', 'PR1 1AA')
        ->assertJsonPath('data.country_code', 'GB')->assertJsonPath('data.timezone', 'Europe/London')->assertJsonPath('data.longitude', -2.703)->assertJsonPath('data.latitude', 53.763);
    $row = DB::selectOne('SELECT ST_SRID(location) AS srid, ST_X(location) AS longitude, ST_Y(location) AS latitude FROM depots WHERE public_id = ?', [$created->json('data.id')]);
    expect((int) $row->srid)->toBe(4326)->and((float) $row->longitude)->toBe(-2.703)->and((float) $row->latitude)->toBe(53.763);
    $index = DB::selectOne("SELECT indexdef FROM pg_indexes WHERE indexname = 'depots_location_gist'");
    expect($index->indexdef)->toContain('USING gist');
    $this->getJson($this->prefix.'/depots/'.$created->json('data.id'))->assertOk();
});

it('geocodes a depot postcode when the CRM does not submit coordinates', function (): void {
    $geocoder = new class implements PostcodeGeocoder
    {
        public function locate(string $postcode, bool $permanent = false): array
        {
            expect($postcode)->toBe('PR1 1AA')->and($permanent)->toBeTrue();

            return ['longitude' => -2.703, 'latitude' => 53.763];
        }
    };
    $this->app->instance(PostcodeGeocoder::class, $geocoder);

    $this->postJson($this->prefix.'/depots', array_diff_key($this->depotData, array_flip(['longitude', 'latitude'])))
        ->assertCreated()->assertJsonPath('data.longitude', -2.703)->assertJsonPath('data.latitude', 53.763);
});

it('validates depot coordinate pairs, status and tenant ownership input', function (): void {
    $this->postJson($this->prefix.'/depots', array_replace($this->depotData, ['longitude' => 181]))->assertUnprocessable();
    $this->postJson($this->prefix.'/depots', array_replace($this->depotData, ['latitude' => null]))->assertUnprocessable();
    $this->postJson($this->prefix.'/depots', $this->depotData + ['organisation_id' => 1000])->assertUnprocessable();
    $this->postJson($this->prefix.'/depots', $this->depotData + ['status' => 'inactive', 'is_primary' => true])->assertUnprocessable();
    expect(Depot::query()->where('organisation_id', $this->organisation->getKey())->count())->toBe(0);
});

it('changes primary depot transactionally and clears primary designation on deactivation', function (): void {
    $first = $this->postJson($this->prefix.'/depots', $this->depotData + ['is_primary' => true])->assertCreated()->json('data.id');
    $second = $this->postJson($this->prefix.'/depots', array_replace($this->depotData, ['name' => 'Second base']))->assertCreated()->json('data.id');
    $this->postJson($this->prefix.'/depots/'.$second.'/primary')->assertOk()->assertJsonPath('data.is_primary', true);
    $this->getJson($this->prefix.'/depots/'.$first)->assertOk()->assertJsonPath('data.is_primary', false);
    expect(Depot::query()->where('organisation_id', $this->organisation->getKey())->where('is_primary', true)->count())->toBe(1);
    $this->postJson($this->prefix.'/depots/'.$second.'/deactivate')->assertOk()->assertJsonPath('data.is_primary', false)->assertJsonPath('data.status', 'inactive');
    $this->postJson($this->prefix.'/depots/'.$second.'/primary')->assertUnprocessable();
    expect(Depot::query()->where('organisation_id', $this->organisation->getKey())->where('is_primary', true)->count())->toBe(0);
    $this->patchJson($this->prefix.'/depots/'.$second, ['status' => 'active', 'is_primary' => true])->assertOk();
    $target = Depot::query()->where('public_id', $first)->firstOrFail();
    expect(fn () => DB::transaction(fn () => $target->forceFill(['is_primary' => true])->save()))->toThrow(QueryException::class);
});

it('rejects foreign parent and nested operational identifiers with unchanged tenant B records', function (): void {
    $ownerB = User::factory()->create();
    $orgB = app(RegisterOrganisation::class)->handle($ownerB, ['name' => 'Operations B', 'slug' => 'operations-b', 'type' => 'transport_company'], null);
    $this->app['auth']->forgetGuards();
    $this->actingAs($ownerB, 'web');
    $prefixB = '/api/v1/organisations/'.$orgB->public_id;
    $depotB = $this->postJson($prefixB.'/depots', $this->depotData)->assertCreated()->json('data.id');
    $serviceB = $this->postJson($prefixB.'/services', ['service_id' => TransportService::query()->value('public_id')])->assertCreated()->json('data.id');
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web');
    $this->getJson($prefixB.'/depots/'.$depotB)->assertNotFound();
    $this->getJson($this->prefix.'/depots/'.$depotB)->assertNotFound();
    $this->patchJson($this->prefix.'/depots/'.$depotB, ['name' => 'Intrusion'])->assertNotFound();
    $this->postJson($this->prefix.'/depots/'.$depotB.'/primary')->assertNotFound();
    $this->getJson($this->prefix.'/services/'.$serviceB)->assertNotFound();
    $this->patchJson($this->prefix.'/services/'.$serviceB, ['is_enabled' => false])->assertNotFound();
    expect(Depot::query()->where('public_id', $depotB)->value('name'))->toBe('Preston base')
        ->and(OrganisationService::query()->where('public_id', $serviceB)->value('is_enabled'))->toBeTrue();
});

it('enforces read-only permissions and immediately rejects revoked membership', function (): void {
    $member = OrganisationMembership::query()->where('organisation_id', $this->organisation->getKey())->firstOrFail();
    // Fixture setup changes role; actual policies and tenant middleware remain enabled.
    $member->update(['role_id' => AccessRole::query()->where('key', 'organisation.viewer')->value('id')]);
    $this->getJson($this->prefix.'/depots')->assertOk();
    $this->getJson($this->prefix.'/services')->assertOk();
    $this->postJson($this->prefix.'/depots', $this->depotData)->assertForbidden();
    $this->postJson($this->prefix.'/services', ['service_id' => TransportService::query()->value('public_id')])->assertForbidden();
    $member->update(['status' => 'revoked']);
    $this->getJson($this->prefix.'/depots')->assertNotFound();
    $this->getJson($this->prefix.'/services')->assertNotFound();
});
