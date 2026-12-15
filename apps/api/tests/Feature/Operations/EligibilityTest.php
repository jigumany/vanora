<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Models\TransportService;
use App\Models\User;
use App\Models\VehicleType;
use Carbon\CarbonImmutable;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\ComplianceDocumentTypeSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class, ComplianceDocumentTypeSeeder::class]);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Eligibility A', 'slug' => 'eligibility-a', 'type' => 'transport_company'], null);
    $this->organisation->forceFill(['status' => 'active', 'verification_status' => 'approved'])->save();
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web');
    $this->base = '/api/v1/organisations/'.$this->organisation->public_id;

    $this->service = $this->postJson($this->base.'/services', ['service_id' => TransportService::query()->firstOrFail()->public_id])->assertCreated()->json('data.id');
    $this->postJson($this->base.'/service-areas', ['name' => 'Preston postcodes', 'coverage_type' => 'postcode', 'purpose' => 'both', 'postcode_pattern' => 'PR1'])->assertCreated();
    $this->vehicle = $this->postJson($this->base.'/vehicles', ['registration_number' => 'ELIGIBLE1', 'vehicle_type_id' => VehicleType::query()->firstOrFail()->public_id])->assertCreated()->json('data.id');
    $this->patchJson($this->base.'/vehicles/'.$this->vehicle, ['status' => 'active', 'capacity_verified' => true, 'internal_length_mm' => 3000, 'internal_width_mm' => 1600, 'internal_height_mm' => 1500, 'usable_payload_grams' => 1000000])->assertOk();

    $membership = $this->organisation->memberships()->where('user_id', $this->owner->getKey())->firstOrFail();
    $this->driver = $this->postJson($this->base.'/workforce', ['membership_id' => $membership->public_id, 'can_drive' => true])->assertCreated()->json('data.id');
    $this->patchJson($this->base.'/workforce/'.$this->driver, ['status' => 'active', 'driving_status' => 'verified', 'licence_categories' => 'B', 'licence_expires_on' => now()->addYear()->toDateString()])->assertOk();
    $this->putJson($this->base.'/workforce/'.$this->driver.'/vehicles', ['vehicles' => [['id' => $this->vehicle, 'effective_on' => now()->toDateString(), 'expires_on' => now()->addYear()->toDateString()]]])->assertOk();

    $this->start = CarbonImmutable::now('Europe/London')->addDays(5)->startOfDay()->setTime(10, 0);
    $this->end = $this->start->addHours(2);
    foreach ([['vehicle', $this->vehicle], ['workforce', $this->driver]] as [$type, $id]) {
        $this->postJson($this->base.'/availability/'.$type.'/'.$id.'/exceptions', [
            'kind' => 'available', 'reason' => 'Fixture availability',
            'starts_at' => $this->start->toIso8601String(), 'ends_at' => $this->end->toIso8601String(),
        ])->assertCreated();
    }
});

it('returns eligible only when service, coverage, capacity, driver authorisation and availability agree', function (): void {
    $this->postJson($this->base.'/operational-eligibility/check', eligibilityInput())
        ->assertOk()->assertJsonPath('eligible', true)->assertJsonPath('reasons', [])->assertJsonPath('availability_is_schedule_only', true);
});

it('returns structured reasons for incomplete coverage and manual review', function (): void {
    DB::table('service_areas')->where('organisation_id', $this->organisation->getKey())->update(['is_active' => false]);
    DB::table('organisation_services')->where('public_id', $this->service)->update(['manual_review_required' => true]);

    $this->postJson($this->base.'/operational-eligibility/check', eligibilityInput())
        ->assertOk()->assertJsonPath('eligible', false)
        ->assertJsonFragment(['MANUAL_REVIEW_REQUIRED'])
        ->assertJsonFragment(['COLLECTION_OUTSIDE_COVERAGE'])
        ->assertJsonFragment(['DELIVERY_OUTSIDE_COVERAGE']);
});

it('does not resolve nested vehicle or driver identifiers from another tenant', function (): void {
    $other = User::factory()->create();
    $otherOrganisation = app(RegisterOrganisation::class)->handle($other, ['name' => 'Eligibility B', 'slug' => 'eligibility-b', 'type' => 'transport_company'], null);
    $this->app['auth']->forgetGuards();
    $this->actingAs($other, 'web');
    $this->postJson('/api/v1/organisations/'.$otherOrganisation->public_id.'/vehicles', ['registration_number' => 'FOREIGN1', 'vehicle_type_id' => VehicleType::query()->firstOrFail()->public_id])->assertCreated();
    $otherMembership = $otherOrganisation->memberships()->where('user_id', $other->getKey())->firstOrFail();
    $otherDriver = $this->postJson('/api/v1/organisations/'.$otherOrganisation->public_id.'/workforce', ['membership_id' => $otherMembership->public_id, 'can_drive' => true])->assertCreated()->json('data.id');

    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web');
    $this->postJson($this->base.'/operational-eligibility/check', eligibilityInput(['driver_id' => $otherDriver]))->assertNotFound();
});

function eligibilityInput(array $overrides = []): array
{
    return array_replace([
        'service_id' => test()->service,
        'vehicle_id' => test()->vehicle,
        'driver_id' => test()->driver,
        'starts_at' => test()->start->toIso8601String(),
        'ends_at' => test()->end->toIso8601String(),
        'collection' => ['longitude' => -2.703, 'latitude' => 53.763, 'postcode' => 'PR1 2AR'],
        'delivery' => ['longitude' => -2.704, 'latitude' => 53.764, 'postcode' => 'PR1 3BB'],
    ], $overrides);
}
