<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Schedule A', 'slug' => 'schedule-a', 'type' => 'transport_company'], null);
    $this->actingAs($this->owner, 'web');
    $this->base = '/api/v1/organisations/'.$this->organisation->public_id.'/availability/organisation/'.$this->organisation->public_id;
});

it('combines adjacent schedules and applies half-open unavailable exceptions', function (): void {
    $first = ['weekday' => 1, 'starts_at_local' => '08:00', 'ends_at_local' => '12:00', 'overnight' => false];
    $second = ['weekday' => 1, 'starts_at_local' => '12:00', 'ends_at_local' => '18:00', 'overnight' => false];
    $this->postJson($this->base.'/schedules', $first)->assertCreated();
    $this->postJson($this->base.'/schedules', $second)->assertCreated();
    $window = ['starts_at' => '2026-12-14T11:00:00+00:00', 'ends_at' => '2026-12-14T13:00:00+00:00'];
    $this->postJson($this->base.'/check', $window)->assertOk()->assertJsonPath('available', true);
    $this->postJson($this->base.'/exceptions', ['kind' => 'unavailable', 'reason' => 'Break', 'starts_at' => '2026-12-14T13:00:00+00:00', 'ends_at' => '2026-12-14T14:00:00+00:00'])->assertCreated();
    $this->postJson($this->base.'/check', $window)->assertOk()->assertJsonPath('available', true);
    $window['ends_at'] = '2026-12-14T13:01:00+00:00';
    $this->postJson($this->base.'/check', $window)->assertOk()->assertJsonPath('reasons.0', 'unavailable_exception');
});

it('handles overnight shifts across London daylight saving changes', function (): void {
    $this->postJson($this->base.'/schedules', ['weekday' => 6, 'starts_at_local' => '22:00', 'ends_at_local' => '04:00', 'overnight' => true])->assertCreated();
    $this->postJson($this->base.'/check', ['starts_at' => '2027-03-27T23:30:00+00:00', 'ends_at' => '2027-03-28T02:30:00+00:00'])->assertOk()->assertJsonPath('available', true);
    $this->postJson($this->base.'/check', ['starts_at' => '2027-10-30T22:30:00+00:00', 'ends_at' => '2027-10-31T03:30:00+00:00'])->assertOk()->assertJsonPath('available', true);
});

it('keeps foreign tenant schedules and exceptions unchanged', function (): void {
    $ownerB = User::factory()->create();
    $organisationB = app(RegisterOrganisation::class)->handle($ownerB, ['name' => 'Schedule B', 'slug' => 'schedule-b', 'type' => 'transport_company'], null);
    $this->actingAs($ownerB, 'web');
    $baseB = '/api/v1/organisations/'.$organisationB->public_id.'/availability/organisation/'.$organisationB->public_id;
    $schedule = $this->postJson($baseB.'/schedules', ['weekday' => 1, 'starts_at_local' => '08:00', 'ends_at_local' => '17:00', 'overnight' => false])->assertCreated()->json('data.public_id');
    $exception = $this->postJson($baseB.'/exceptions', ['kind' => 'unavailable', 'reason' => 'Leave', 'starts_at' => '2026-12-14T08:00:00+00:00', 'ends_at' => '2026-12-14T17:00:00+00:00'])->assertCreated()->json('data.public_id');
    $this->actingAs($this->owner, 'web');
    $this->putJson($this->base.'/schedules/'.$schedule, ['weekday' => 1, 'starts_at_local' => '09:00', 'ends_at_local' => '17:00', 'overnight' => false])->assertNotFound();
    $this->deleteJson($this->base.'/exceptions/'.$exception)->assertNotFound();
    $this->getJson('/api/v1/organisations/'.$this->organisation->public_id.'/availability/organisation/'.$organisationB->public_id.'/schedules')->assertNotFound();
    expect(DB::table('working_intervals')->where('public_id', $schedule)->value('starts_at_local'))->toBe('08:00:00');
    expect(DB::table('availability_exceptions')->where('public_id', $exception)->exists())->toBeTrue();
});

it('lets negative exceptions override additional availability and enforces an exact fourteen-day bound', function (): void {
    $this->postJson($this->base.'/schedules', ['weekday' => 1, 'starts_at_local' => '08:00', 'ends_at_local' => '17:00', 'overnight' => false])->assertCreated();
    $this->postJson($this->base.'/exceptions', ['kind' => 'available', 'reason' => 'Extra hours', 'starts_at' => '2026-12-14T08:00:00.000Z', 'ends_at' => '2026-12-14T18:00:00.000Z'])->assertCreated();
    $this->postJson($this->base.'/exceptions', ['kind' => 'unavailable', 'reason' => 'Leave', 'starts_at' => '2026-12-14T10:00:00Z', 'ends_at' => '2026-12-14T11:00:00Z'])->assertCreated();
    $this->getJson($this->base.'/schedules')->assertOk()->assertJsonMissingPath('data.0.organisation_id')->assertJsonMissingPath('data.0.resource_id');
    $this->postJson($this->base.'/check', ['starts_at' => '2026-12-14T09:00:00Z', 'ends_at' => '2026-12-14T10:00:00Z'])->assertOk()->assertJsonPath('available', true);
    $this->postJson($this->base.'/check', ['starts_at' => '2026-12-14T09:59:00Z', 'ends_at' => '2026-12-14T10:01:00Z'])->assertOk()->assertJsonPath('reasons.0', 'unavailable_exception');
    $this->postJson($this->base.'/check', ['starts_at' => '2026-12-14T00:00:00Z', 'ends_at' => '2026-12-28T00:00:01Z'])->assertUnprocessable();
});
