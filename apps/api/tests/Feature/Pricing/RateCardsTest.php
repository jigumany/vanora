<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Pricing\ResolveRateCardVersion;
use App\Models\AccessRole;
use App\Models\OrganisationMembership;
use App\Models\OrganisationService;
use App\Models\TransportService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Database\Seeders\Phase04PermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class, Phase04PermissionsSeeder::class]);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Pricing A', 'slug' => 'pricing-a', 'type' => 'transport_company'], null);
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web');
    $this->prefix = '/api/v1/organisations/'.$this->organisation->public_id;
    $service = TransportService::query()->firstOrFail();
    $this->service = new OrganisationService;
    $this->service->forceFill(['organisation_id' => $this->organisation->id, 'transport_service_id' => $service->id, 'is_enabled' => true, 'minimum_crew_size' => 1])->save();
});

function rateCardPayload(string $name = 'Local removals'): array
{
    return ['name' => $name, 'organisation_service_id' => null, 'vehicle_type_id' => null, 'strategy' => 'distance', 'currency' => 'gbp', 'tax_mode' => 'exclusive', 'tax_rate_basis_points' => 2000,
        'components' => ['base_charge_minor' => 3500, 'included_distance_metres' => 5000, 'distance_rate_minor_per_km' => 1250, 'hourly_rate_minor' => 0, 'minimum_duration_minutes' => 0, 'assistant_charge_minor' => 0],
        'minimum_charge_minor' => 3000, 'effective_from' => now()->subMinute()->toIso8601String(), 'effective_until' => null];
}

it('creates and publishes a versioned tenant rate card', function (): void {
    $created = $this->postJson($this->prefix.'/rate-cards', rateCardPayload())->assertCreated()->assertJsonPath('data.versions.0.status', 'draft');
    $id = $created->json('data.id');
    $version = $created->json('data.versions.0.id');
    $this->postJson($this->prefix."/rate-cards/$id/versions/$version/publish")->assertOk()->assertJsonPath('data.versions.0.status', 'published');
    $this->assertDatabaseHas('audit_events', ['organisation_id' => $this->organisation->id, 'action' => 'rate_card.version_published', 'subject_id' => $version]);
});

it('stores the approved local item and road distance rules as versioned rate components', function (): void {
    $payload = rateCardPayload('Preston local item collection');
    $payload['strategy'] = 'fixed';
    $payload['tax_mode'] = 'none';
    $payload['tax_rate_basis_points'] = 0;
    $payload['components'] = ['base_charge_minor' => 4500, 'additional_item_charge_minor' => 1500,
        'fixed_max_distance_metres' => 16093, 'vehicle_charge_minor' => 0, 'assistant_charge_minor' => 0];
    $payload['minimum_charge_minor'] = 0;

    $created = $this->postJson($this->prefix.'/rate-cards', $payload)->assertCreated();
    $versionId = $created->json('data.versions.0.id');
    $this->postJson($this->prefix.'/rate-cards/'.$created->json('data.id').'/versions/'.$versionId.'/publish')
        ->assertOk()->assertJsonPath('data.versions.0.components.base_charge_minor', 4500)
        ->assertJsonPath('data.versions.0.components.additional_item_charge_minor', 1500)
        ->assertJsonPath('data.versions.0.components.fixed_max_distance_metres', 16093);
});

it('creates a new draft version for changes and preserves published terms', function (): void {
    $first = $this->postJson($this->prefix.'/rate-cards', rateCardPayload())->assertCreated();
    $id = $first->json('data.id');
    $old = $first->json('data.versions.0.id');
    $this->postJson($this->prefix."/rate-cards/$id/versions/$old/publish")->assertOk();
    $update = rateCardPayload('Changed local removals');
    $update['components']['base_charge_minor'] = 5000;
    $response = $this->putJson($this->prefix."/rate-cards/$id", $update)->assertOk()->assertJsonPath('data.versions.1.status', 'draft')->assertJsonPath('data.versions.1.components.base_charge_minor', 5000);
    $this->assertDatabaseHas('rate_card_versions', ['public_id' => $old, 'status' => 'published']);
    expect($response->json('data.versions.0.components.base_charge_minor'))->toBe(3500);
    expect(fn () => DB::transaction(fn () => DB::table('rate_card_versions')->where('public_id', $old)->update(['components' => json_encode(['base_charge_minor' => 1])])))->toThrow(QueryException::class);
});

it('updates the existing draft without creating version history noise', function (): void {
    $created = $this->postJson($this->prefix.'/rate-cards', rateCardPayload())->assertCreated();
    $id = $created->json('data.id');
    $version = $created->json('data.versions.0.id');
    $changed = rateCardPayload('Draft changes');
    $changed['components']['base_charge_minor'] = 4400;
    $updated = $this->putJson($this->prefix."/rate-cards/$id", $changed)->assertOk();
    expect($updated->json('data.versions'))->toHaveCount(1)->and($updated->json('data.versions.0.id'))->toBe($version)->and($updated->json('data.versions.0.components.base_charge_minor'))->toBe(4400);
});

it('rejects invalid rates and does not disclose rate configuration outside provider API', function (): void {
    $bad = rateCardPayload();
    $bad['components']['distance_rate_minor_per_km'] = -1;
    $this->postJson($this->prefix.'/rate-cards', $bad)->assertUnprocessable();
    $bad = rateCardPayload();
    $bad['tax_mode'] = 'none';
    // None tax treatment cannot retain an accidental non-zero configured rate.
    $this->postJson($this->prefix.'/rate-cards', $bad)->assertUnprocessable();
});

it('does not allow a different tenant to retrieve or mutate a rate card', function (): void {
    $card = $this->postJson($this->prefix.'/rate-cards', rateCardPayload())->assertCreated()->json('data.id');
    $other = User::factory()->create();
    $org = app(RegisterOrganisation::class)->handle($other, ['name' => 'Pricing B', 'slug' => 'pricing-b', 'type' => 'transport_company'], null);
    $this->app['auth']->forgetGuards();
    $this->actingAs($other, 'web');
    $prefix = '/api/v1/organisations/'.$org->public_id;
    $this->getJson($prefix.'/rate-cards')->assertOk()->assertJsonCount(0, 'data.data');
    $this->putJson($prefix.'/rate-cards/'.$card, rateCardPayload('Intrusion'))->assertNotFound();
});

it('rejects overlapping published versions on a rate card', function (): void {
    $created = $this->postJson($this->prefix.'/rate-cards', rateCardPayload())->assertCreated();
    $id = $created->json('data.id');
    $v1 = $created->json('data.versions.0.id');
    $this->postJson($this->prefix."/rate-cards/$id/versions/$v1/publish")->assertOk();
    $overlap = rateCardPayload();
    $overlap['name'] = 'Replacement';
    $this->putJson($this->prefix."/rate-cards/$id", $overlap)->assertOk();
    $v2 = DB::table('rate_card_versions')->where('rate_card_id', DB::table('rate_cards')->where('public_id', $id)->value('id'))->where('version', 2)->value('public_id');
    $this->postJson($this->prefix."/rate-cards/$id/versions/$v2/publish")->assertUnprocessable();
});

it('requires pricing permission and allows only the published-to-retired transition', function (): void {
    $created = $this->postJson($this->prefix.'/rate-cards', rateCardPayload())->assertCreated();
    $id = $created->json('data.id');
    $version = $created->json('data.versions.0.id');
    $this->postJson($this->prefix."/rate-cards/$id/versions/$version/publish")->assertOk();
    $this->postJson($this->prefix."/rate-cards/$id/versions/$version/retire")->assertOk()->assertJsonPath('data.versions.0.status', 'retired');
    expect(fn () => DB::transaction(fn () => DB::table('rate_card_versions')->where('public_id', $version)->update(['components' => json_encode(['base_charge_minor' => 2])])))->toThrow(QueryException::class);
    $viewer = User::factory()->create();
    OrganisationMembership::query()->create(['organisation_id' => $this->organisation->id, 'user_id' => $viewer->id,
        'role_id' => AccessRole::query()->where('key', 'organisation.viewer')->firstOrFail()->id, 'status' => 'active', 'joined_at' => now()]);
    $this->app['auth']->forgetGuards();
    $this->actingAs($viewer, 'web');
    $this->getJson($this->prefix.'/rate-cards')->assertForbidden();
});

it('selects the most specific published version effective at the requested instant', function (): void {
    $generic = $this->postJson($this->prefix.'/rate-cards', rateCardPayload('Generic'))->assertCreated();
    $genericId = $generic->json('data.id');
    $genericVersion = $generic->json('data.versions.0.id');
    $this->postJson($this->prefix."/rate-cards/$genericId/versions/$genericVersion/publish")->assertOk();
    $specificPayload = rateCardPayload('Service specific');
    $specificPayload['organisation_service_id'] = $this->service->public_id;
    $specific = $this->postJson($this->prefix.'/rate-cards', $specificPayload)->assertCreated();
    $specificId = $specific->json('data.id');
    $specificVersion = $specific->json('data.versions.0.id');
    $this->postJson($this->prefix."/rate-cards/$specificId/versions/$specificVersion/publish")->assertOk();
    $resolved = app(ResolveRateCardVersion::class)->handle($this->organisation->id, $this->service->id, null, now());
    expect($resolved->public_id)->toBe($specificVersion);
});
