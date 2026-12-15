<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Pricing\CalculatePrice;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Models\AccessRole;
use App\Models\OrganisationMembership;
use App\Models\OrganisationService;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\RateCard;
use App\Models\RateCardVersion;
use App\Models\TransportService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Database\Seeders\Phase04PermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class, Phase04PermissionsSeeder::class]);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Pricing Preview', 'slug' => 'pricing-preview', 'type' => 'transport_company'], null);
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web');
    $this->prefix = '/api/v1/organisations/'.$this->organisation->public_id;
    $this->transportService = TransportService::query()->firstOrFail();
    $this->service = new OrganisationService;
    $this->service->forceFill(['organisation_id' => $this->organisation->id, 'transport_service_id' => $this->transportService->id, 'is_enabled' => true, 'minimum_crew_size' => 1])->save();
});

it('previews a draft rate card server-side without exposing its configuration', function (): void {
    $card = new RateCard;
    $card->forceFill(['organisation_id' => $this->organisation->id, 'name' => 'Preview card', 'is_active' => true, 'created_by' => $this->owner->id])->save();
    $version = new RateCardVersion;
    $version->forceFill(['rate_card_id' => $card->id, 'version' => 1, 'status' => 'draft', 'strategy' => 'distance', 'currency' => 'GBP', 'tax_mode' => 'exclusive', 'tax_rate_basis_points' => 2000,
        'components' => ['base_charge_minor' => 3500, 'included_distance_metres' => 5000, 'distance_rate_minor_per_km' => 1250], 'minimum_charge_minor' => 3000,
        'effective_from' => now()->subMinute(), 'created_by' => $this->owner->id])->save();

    $response = $this->postJson($this->prefix."/rate-cards/$card->public_id/versions/$version->public_id/preview", ['distance_metres' => 20000])->assertOk();
    $response->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.currency', 'GBP')->assertJsonPath('data.subtotal_minor', 22250)
        ->assertJsonPath('data.tax_minor', 4450)->assertJsonPath('data.total_minor', 26700);
    expect(array_sum(array_column($response->json('data.lines'), 'total_minor')))->toBe(26700)
        ->and($response->json('data.components'))->toBeNull();
});

it('rejects foreign tenant rate-card preview and users without pricing permission', function (): void {
    $card = new RateCard;
    $card->forceFill(['organisation_id' => $this->organisation->id, 'name' => 'Private card', 'is_active' => true, 'created_by' => $this->owner->id])->save();
    $version = new RateCardVersion;
    $version->forceFill(['rate_card_id' => $card->id, 'version' => 1, 'status' => 'draft', 'strategy' => 'fixed', 'currency' => 'GBP', 'tax_mode' => 'none', 'tax_rate_basis_points' => 0, 'components' => ['base_charge_minor' => 3000], 'minimum_charge_minor' => 0, 'effective_from' => now()->subMinute(), 'created_by' => $this->owner->id])->save();
    $other = User::factory()->create();
    $otherOrganisation = app(RegisterOrganisation::class)->handle($other, ['name' => 'Pricing Other', 'slug' => 'pricing-other', 'type' => 'transport_company'], null);
    $this->app['auth']->forgetGuards();
    $this->actingAs($other, 'web');
    $this->postJson('/api/v1/organisations/'.$otherOrganisation->public_id."/rate-cards/$card->public_id/versions/$version->public_id/preview", [])->assertNotFound();
    $viewer = User::factory()->create();
    OrganisationMembership::query()->create(['organisation_id' => $this->organisation->id, 'user_id' => $viewer->id, 'role_id' => AccessRole::query()->where('key', 'organisation.viewer')->firstOrFail()->id, 'status' => 'active', 'joined_at' => now()]);
    $this->app['auth']->forgetGuards();
    $this->actingAs($viewer, 'web');
    $this->postJson($this->prefix."/rate-cards/$card->public_id/versions/$version->public_id/preview", [])->assertForbidden();
});

it('recalculates manual pricing adjustments with permission, reasoned audit and reconciled totals', function (): void {
    $quoteRequest = QuoteRequest::query()->create(['provider_organisation_id' => $this->organisation->id, 'contact_name' => 'Customer', 'contact_email' => 'customer@example.test', 'channel' => 'direct', 'transport_service_id' => $this->transportService->id,
        'journey' => ['collection' => [], 'delivery' => []], 'collection_access' => [], 'delivery_access' => [], 'status' => 'draft', 'inventory_confirmed' => false, 'contact_verified_at' => now()]);
    $quotation = Quotation::query()->create(['provider_organisation_id' => $this->organisation->id, 'quote_request_id' => $quoteRequest->id, 'quote_number' => 'VN-Q-0000991', 'latest_revision' => 1, 'status' => 'draft', 'created_by' => $this->owner->id]);
    $rateCard = ['strategy' => 'fixed', 'currency' => 'GBP', 'components' => ['base_charge_minor' => 3500], 'tax' => ['mode' => 'exclusive', 'rate_basis_points' => 2000], 'minimum_charge_minor' => 0];
    $pricing = app(CalculatePrice::class)->handle($rateCard, ['rate_card_version_id' => 1])->toArray();
    $requestFingerprint = app(QuoteRequestFingerprint::class)->make($quoteRequest);
    $snapshot = ['schema_version' => 1, 'calculation' => ['pricing' => $pricing, 'rate_card' => $rateCard, 'pricing_inputs' => ['rate_card_version_id' => 1],
        'snapshot' => ['request_fingerprint' => $requestFingerprint]]];
    $revision = QuotationRevision::query()->create(['quotation_id' => $quotation->id, 'revision_number' => 1, 'type' => 'estimated', 'status' => 'draft', 'currency' => 'GBP', 'snapshot' => $snapshot, 'terms_version' => 'test-1', 'customer_terms' => 'Test terms', 'created_by' => $this->owner->id]);

    $response = $this->postJson($this->prefix."/quotations/$quotation->public_id/pricing-adjustments", ['amount_minor' => 1250, 'description' => 'Confirmed parking and access', 'reason' => 'Customer supplied additional access details.'])->assertOk();
    $response->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.pricing.total_minor', 5700);
    $calculation = $revision->refresh()->snapshot['calculation'];
    expect(array_sum(array_column($calculation['pricing']['lines'], 'total_minor')))->toBe(5700)
        ->and($calculation['snapshot']['manual_adjustment']['reason'])->toBe('Customer supplied additional access details.')
        ->and(collect($calculation['pricing']['lines'])->firstWhere('code', 'surcharge_manual_adjustment')['description'])->toBe('Confirmed parking and access');
    $this->assertDatabaseHas('audit_events', ['organisation_id' => $this->organisation->id, 'action' => 'quotation.pricing.adjusted', 'subject_id' => $quotation->public_id, 'reason' => 'Customer supplied additional access details.']);
    $event = DB::table('audit_events')->where('action', 'quotation.pricing.adjusted')->where('subject_id', $quotation->public_id)->first();
    expect(json_decode($event->before, true)['total_minor'])->toBe(4200)->and(json_decode($event->after, true)['total_minor'])->toBe(5700);
});

it('denies manual adjustment without override permission and rejects an unaffordable discount', function (): void {
    $quoteRequest = QuoteRequest::query()->create(['provider_organisation_id' => $this->organisation->id, 'contact_name' => 'Customer', 'contact_email' => 'customer@example.test', 'channel' => 'direct', 'transport_service_id' => $this->transportService->id, 'journey' => [], 'collection_access' => [], 'delivery_access' => []]);
    $quotation = Quotation::query()->create(['provider_organisation_id' => $this->organisation->id, 'quote_request_id' => $quoteRequest->id, 'quote_number' => 'VN-Q-0000992', 'latest_revision' => 1, 'status' => 'draft', 'created_by' => $this->owner->id]);
    $rateCard = ['strategy' => 'fixed', 'currency' => 'GBP', 'components' => ['base_charge_minor' => 3500], 'tax' => ['mode' => 'none'], 'minimum_charge_minor' => 0];
    $pricing = app(CalculatePrice::class)->handle($rateCard, ['rate_card_version_id' => 1])->toArray();
    QuotationRevision::query()->create(['quotation_id' => $quotation->id, 'revision_number' => 1, 'type' => 'estimated', 'status' => 'draft', 'currency' => 'GBP', 'snapshot' => ['calculation' => ['pricing' => $pricing, 'rate_card' => $rateCard, 'pricing_inputs' => ['rate_card_version_id' => 1], 'snapshot' => []]], 'terms_version' => 'test-1', 'customer_terms' => 'Test terms', 'created_by' => $this->owner->id]);
    $this->postJson($this->prefix."/quotations/$quotation->public_id/pricing-adjustments", ['amount_minor' => -5000, 'description' => 'Large reduction', 'reason' => 'Requested reduction for this customer.'])->assertUnprocessable();
    $viewer = User::factory()->create();
    OrganisationMembership::query()->create(['organisation_id' => $this->organisation->id, 'user_id' => $viewer->id, 'role_id' => AccessRole::query()->where('key', 'organisation.dispatcher')->firstOrFail()->id, 'status' => 'active', 'joined_at' => now()]);
    $this->app['auth']->forgetGuards();
    $this->actingAs($viewer, 'web');
    $this->postJson($this->prefix."/quotations/$quotation->public_id/pricing-adjustments", ['amount_minor' => 100, 'description' => 'Manual addition', 'reason' => 'Documented adjustment for access.'])->assertForbidden();
    $this->assertDatabaseMissing('audit_events', ['action' => 'quotation.pricing.adjusted', 'subject_id' => $quotation->public_id]);
});
