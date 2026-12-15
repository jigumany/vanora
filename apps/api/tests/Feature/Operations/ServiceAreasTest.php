<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Models\ServiceArea;
use App\Models\TransportService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class]);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Coverage A', 'slug' => 'coverage-a', 'type' => 'transport_company'], null);
    $this->actingAs($this->owner, 'web');
    $this->prefix = '/api/v1/organisations/'.$this->organisation->public_id;
});

it('checks collection and delivery separately with radius and postcode coverage', function (): void {
    $depot = $this->postJson($this->prefix.'/depots', ['name' => 'Preston', 'address_line_1' => '1 Test Street', 'city' => 'Preston', 'postcode' => 'PR1 1AA', 'longitude' => -2.703, 'latitude' => 53.763])->assertCreated()->json('data.id');
    $service = $this->postJson($this->prefix.'/services', ['service_id' => TransportService::query()->firstOrFail()->public_id])->assertCreated()->json('data.id');
    $this->postJson($this->prefix.'/service-areas', ['name' => 'Local collections', 'coverage_type' => 'radius', 'purpose' => 'collection', 'depot_id' => $depot, 'radius_metres' => 1000])->assertCreated();
    $this->postJson($this->prefix.'/service-areas', ['name' => 'Preston deliveries', 'coverage_type' => 'postcode', 'purpose' => 'delivery', 'postcode_pattern' => 'pr1'])->assertCreated()->assertJsonPath('data.postcode_pattern', 'PR1');
    $input = ['service_id' => $service, 'collection' => ['longitude' => -2.703, 'latitude' => 53.763, 'postcode' => 'PR1 1AA'], 'delivery' => ['longitude' => -2.8, 'latitude' => 53.7, 'postcode' => 'PR1 2BB']];
    $this->postJson($this->prefix.'/service-areas/check-coverage', $input)->assertOk()->assertJsonPath('eligible', true);
    $input['delivery']['postcode'] = 'PR2 2BB';
    $this->postJson($this->prefix.'/service-areas/check-coverage', $input)->assertOk()->assertJsonPath('eligible', false)->assertJsonPath('reasons.0', 'delivery_outside_coverage');
});

it('rejects foreign service area mutation without changing the target', function (): void {
    $ownerB = User::factory()->create();
    $orgB = app(RegisterOrganisation::class)->handle($ownerB, ['name' => 'Coverage B', 'slug' => 'coverage-b', 'type' => 'transport_company'], null);
    $this->actingAs($ownerB, 'web');
    $prefixB = '/api/v1/organisations/'.$orgB->public_id;
    $area = $this->postJson($prefixB.'/service-areas', ['name' => 'B area', 'coverage_type' => 'postcode', 'purpose' => 'both', 'postcode_pattern' => 'PR1'])->assertCreated()->json('data.id');
    $this->actingAs($this->owner, 'web');
    $this->patchJson($this->prefix.'/service-areas/'.$area, ['name' => 'Intrusion', 'coverage_type' => 'postcode', 'purpose' => 'both', 'postcode_pattern' => 'PR2'])->assertNotFound();
    $this->getJson($this->prefix.'/service-areas/'.$area)->assertNotFound();
    expect(ServiceArea::query()->where('public_id', $area)->value('name'))->toBe('B area');
});

it('accepts a valid polygon and rejects self intersecting boundaries', function (): void {
    $service = $this->postJson($this->prefix.'/services', ['service_id' => TransportService::query()->firstOrFail()->public_id])->assertCreated()->json('data.id');
    $geometry = ['type' => 'Polygon', 'coordinates' => [[[-2.8, 53.7], [-2.6, 53.7], [-2.6, 53.9], [-2.8, 53.9], [-2.8, 53.7]]]];
    $this->postJson($this->prefix.'/service-areas', ['name' => 'Polygon', 'coverage_type' => 'polygon', 'purpose' => 'both', 'polygon_geojson' => $geometry])->assertCreated();
    $this->postJson($this->prefix.'/service-areas/check-coverage', ['service_id' => $service, 'collection' => ['longitude' => -2.7, 'latitude' => 53.8, 'postcode' => 'PR1 1AA'], 'delivery' => ['longitude' => -2.8, 'latitude' => 53.8, 'postcode' => 'PR1 1AA']])->assertOk()->assertJsonPath('eligible', true);
    $geometry['coordinates'] = [[[-2.8, 53.7], [-2.6, 53.9], [-2.8, 53.9], [-2.6, 53.7], [-2.8, 53.7]]];
    $this->postJson($this->prefix.'/service-areas', ['name' => 'Invalid', 'coverage_type' => 'polygon', 'purpose' => 'both', 'polygon_geojson' => $geometry])->assertUnprocessable();
});

it('measures radius coverage in geography metres at and beyond the configured boundary', function (): void {
    $depot = $this->postJson($this->prefix.'/depots', ['name' => 'Radius base', 'address_line_1' => '1 Test Street', 'city' => 'Preston', 'postcode' => 'PR1 1AA', 'longitude' => -2.703, 'latitude' => 53.763])->assertCreated()->json('data.id');
    $service = $this->postJson($this->prefix.'/services', ['service_id' => TransportService::query()->firstOrFail()->public_id])->assertCreated()->json('data.id');
    $this->postJson($this->prefix.'/service-areas', ['name' => 'One kilometre', 'coverage_type' => 'radius', 'purpose' => 'both', 'depot_id' => $depot, 'radius_metres' => 1000])->assertCreated();
    $point = static fn (float $metres): object => DB::selectOne('SELECT ST_X(ST_Project(ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?::double precision, radians(90)::double precision)::geometry) AS longitude, ST_Y(ST_Project(ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?::double precision, radians(90)::double precision)::geometry) AS latitude', [-2.703, 53.763, $metres, -2.703, 53.763, $metres]);
    $boundary = $point(1000);
    $this->postJson($this->prefix.'/service-areas/check-coverage', ['service_id' => $service,
        'collection' => ['longitude' => $boundary->longitude, 'latitude' => $boundary->latitude, 'postcode' => 'PR1 1AA'],
        'delivery' => ['longitude' => $boundary->longitude, 'latitude' => $boundary->latitude, 'postcode' => 'PR1 1AA'],
    ])->assertOk()->assertJsonPath('eligible', true);
    $outside = $point(1000.1);
    $this->postJson($this->prefix.'/service-areas/check-coverage', ['service_id' => $service,
        'collection' => ['longitude' => -2.703, 'latitude' => 53.763, 'postcode' => 'PR1 1AA'],
        'delivery' => ['longitude' => $outside->longitude, 'latitude' => $outside->latitude, 'postcode' => 'PR1 1AA'],
    ])->assertOk()->assertJsonPath('eligible', false)->assertJsonPath('delivery_covered', false);
});

it('allows a partial status update without requiring unchanged coverage configuration', function (): void {
    $id = $this->postJson($this->prefix.'/service-areas', ['name' => 'Temporary postcode area', 'coverage_type' => 'postcode', 'purpose' => 'both', 'postcode_pattern' => 'PR1'])
        ->assertCreated()->json('data.id');
    $this->patchJson($this->prefix.'/service-areas/'.$id, ['is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.postcode_pattern', 'PR1');
});
