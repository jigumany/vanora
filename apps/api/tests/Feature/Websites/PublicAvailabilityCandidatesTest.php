<?php

use App\Domains\Availability\ListPublicCollectionCandidates;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Models\OrganisationService;
use App\Models\TransportService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class]);
    $owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($owner, ['name' => 'Availability Candidate Test', 'slug' => 'availability-candidate-test', 'type' => 'transport_company'], null);
    DB::table('organisations')->where('id', $this->organisation->getKey())->update(['status' => 'active', 'timezone' => 'Europe/London']);
    $this->organisation->refresh();
    $this->transportService = TransportService::query()->where('is_active', true)->firstOrFail();
    // The model deliberately keeps tenant and catalogue foreign keys out of
    // mass assignment; this fixture establishes the relationship explicitly.
    $this->service = OrganisationService::query()->forceCreate([
        'organisation_id' => $this->organisation->getKey(), 'transport_service_id' => $this->transportService->getKey(),
        'is_enabled' => true, 'website_visible' => true, 'minimum_notice_minutes' => 60, 'maximum_advance_days' => 15,
        'same_day_accepted' => true,
        'minimum_crew_size' => 1,
    ]);
});

it('does not offer same-day candidate windows when the service disallows same-day requests', function (): void {
    $this->travelTo(new DateTimeImmutable('2027-03-28T05:00:00Z'));
    $this->service->forceFill(['same_day_accepted' => false])->save();
    for ($weekday = 0; $weekday <= 6; $weekday++) {
        DB::table('working_intervals')->insert([
            'public_id' => (string) Str::ulid(), 'organisation_id' => $this->organisation->getKey(), 'resource_type' => 'organisation',
            'resource_id' => $this->organisation->getKey(), 'weekday' => $weekday, 'starts_at_local' => '00:00:00',
            'ends_at_local' => '23:59:00', 'overnight' => false, 'timezone' => 'Europe/London', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $result = app(ListPublicCollectionCandidates::class)->handle($this->organisation->getKey(), $this->transportService->public_id);

    expect($result['days'][0]['date'])->toBe('2027-03-29');
});

it('builds London-local provisional windows from organisation hours when no driver pair is configured', function (): void {
    $this->travelTo(new DateTimeImmutable('2027-03-28T05:00:00Z'));
    for ($weekday = 0; $weekday <= 6; $weekday++) {
        DB::table('working_intervals')->insert([
            'public_id' => (string) Str::ulid(), 'organisation_id' => $this->organisation->getKey(), 'resource_type' => 'organisation',
            'resource_id' => $this->organisation->getKey(), 'weekday' => $weekday, 'starts_at_local' => '00:00:00',
            'ends_at_local' => '23:59:00', 'overnight' => false, 'timezone' => 'Europe/London', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $result = app(ListPublicCollectionCandidates::class)->handle($this->organisation->getKey(), $this->transportService->public_id);
    $today = collect($result['days'])->firstWhere('date', '2027-03-28');
    $first = collect($today['windows'])->first();

    expect($result['timezone'])->toBe('Europe/London')
        ->and($result['first_candidate_date'])->toBe('2027-03-28')
        ->and($result['last_candidate_date'])->toBe('2027-04-12')
        ->and($first['label'])->toBe('08:00–12:00')
        ->and($first['status'])->toBe('provisional')
        ->and($first['starts_at'])->toBe('2027-03-28T07:00:00+00:00')
        ->and($first['ends_at'])->toBe('2027-03-28T11:00:00+00:00');
});

it('bounds date browsing without turning an unlimited service setting into a booking limit', function (): void {
    $this->travelTo(new DateTimeImmutable('2027-03-28T05:00:00Z'));
    $this->service->forceFill(['maximum_advance_days' => null])->save();

    $result = app(ListPublicCollectionCandidates::class)->handle($this->organisation->getKey(), $this->transportService->public_id);

    expect($result['first_candidate_date'])->toBe('2027-03-28')
        ->and($result['last_candidate_date'])->toBe('2027-04-27')
        ->and($result['from_date'])->toBe('2027-03-28')
        ->and($result['through_date'])->toBe('2027-04-10')
        ->and($result['days'])->toHaveCount(14);
});
