<?php

use App\Domains\Geography\PostcodeGeocoder;
use App\Domains\Geography\PostcodeLookupUnavailable;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Outbox\DeliverOutboxEvent;
use App\Domains\Routing\RouteRequest;
use App\Domains\Routing\RouteResult;
use App\Domains\Routing\RouteUnavailable;
use App\Domains\Routing\RoutingProvider;
use App\Mail\QuoteRequestLeadMail;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\OrganisationService;
use App\Models\RateCard;
use App\Models\RateCardVersion;
use App\Models\TransportService;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class]);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner,
        ['name' => 'Estimate Provider', 'slug' => 'estimate-provider', 'type' => 'transport_company'], null);
    DB::table('organisations')->where('id', $this->organisation->getKey())
        ->update(['status' => 'active', 'verification_status' => 'approved']);
    $this->hostname = 'estimate-provider.localhost';
    config(['websites.preview_hosts' => [$this->hostname => $this->organisation->public_id]]);

    $this->transportService = TransportService::query()->where('is_active', true)->firstOrFail();
    $this->service = new OrganisationService;
    $this->service->forceFill(['organisation_id' => $this->organisation->getKey(),
        'transport_service_id' => $this->transportService->getKey(), 'is_enabled' => true,
        'website_visible' => true, 'minimum_crew_size' => 1, 'manual_review_required' => false])->save();
    DB::table('organisation_website_settings')->insert(['organisation_id' => $this->organisation->getKey(),
        'brand_name' => 'Estimate Provider', 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);

    $this->vehicleType = VehicleType::query()->where('is_active', true)->firstOrFail();
    $this->vehicle = Vehicle::query()->forceCreate(['organisation_id' => $this->organisation->getKey(),
        'vehicle_type_id' => $this->vehicleType->getKey(), 'registration_number' => 'TEST123',
        'manufacturer' => 'Test', 'model' => 'Luton', 'internal_length_mm' => 4000,
        'internal_width_mm' => 2000, 'internal_height_mm' => 2200, 'usable_payload_grams' => 750000,
        'gross_vehicle_weight_grams' => 3500000, 'capacity_verified' => true, 'status' => 'active']);

    foreach (['PR1' => 'both', 'PR2' => 'both'] as $postcode => $purpose) {
        DB::table('service_areas')->insert(['public_id' => (string) Str::ulid(),
            'organisation_id' => $this->organisation->getKey(), 'name' => $postcode,
            'coverage_type' => 'postcode', 'purpose' => $purpose, 'postcode_pattern' => $postcode,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    $category = InventoryCategory::query()->firstOrCreate(['code' => 'estimate-test-items'],
        ['name' => 'Estimate test items', 'is_active' => true]);
    $this->item = InventoryItem::query()->create(['category_id' => $category->getKey(),
        'code' => 'estimate-test-sofa', 'name' => 'Sofa', 'length_mm' => 1800,
        'width_mm' => 850, 'height_mm' => 800, 'weight_grams' => 45000,
        'is_active' => true, 'stackable' => true, 'crew_required' => 1]);

    $this->rateCard = new RateCard;
    $this->rateCard->forceFill(['organisation_id' => $this->organisation->getKey(),
        'organisation_service_id' => $this->service->getKey(), 'vehicle_type_id' => $this->vehicleType->getKey(),
        'name' => 'Estimate rules', 'is_active' => true, 'created_by' => $this->owner->getKey()])->save();
    $this->rateVersion = new RateCardVersion;
    $this->rateVersion->forceFill(['rate_card_id' => $this->rateCard->getKey(), 'version' => 1,
        'status' => 'published', 'strategy' => 'fixed', 'currency' => 'GBP', 'tax_mode' => 'none',
        'tax_rate_basis_points' => 0, 'components' => ['base_charge_minor' => 4500,
            'additional_item_charge_minor' => 1500, 'fixed_max_distance_metres' => 16093],
        'minimum_charge_minor' => 0, 'effective_from' => now()->subDay(),
        'created_by' => $this->owner->getKey(), 'published_at' => now()])->save();

    $this->app->instance(PostcodeGeocoder::class, new class implements PostcodeGeocoder
    {
        /** @return array{longitude:float,latitude:float} */
        public function locate(string $postcode, bool $permanent = false): array
        {
            return ['longitude' => -2.7, 'latitude' => 53.76];
        }
    });
    $this->routeDistance = 12000;
    $this->app->instance(RoutingProvider::class, new class($this) implements RoutingProvider
    {
        public function __construct(private readonly object $test) {}

        public function calculate(RouteRequest $request): RouteResult
        {
            if ($this->test->routingUnavailable ?? false) {
                throw new RouteUnavailable('Routing provider unavailable.');
            }

            return new RouteResult('test', 'test', 'estimated', $this->test->routeDistance, 1800);
        }
    });
});

function requestPublicEstimate(object $test, int $quantity = 1, ?string $servicePublicId = null): TestResponse
{
    return $test->postJson('/api/v1/public/websites/'.$test->hostname.'/quote-estimates', [
        'transport_service_id' => $servicePublicId ?? $test->transportService->public_id,
        'collection_postcode' => 'PR1 2AB', 'delivery_postcode' => 'PR2 6LY',
        'items' => [['item_id' => $test->item->public_id, 'quantity' => $quantity]],
    ]);
}

it('calculates approved local item totals through the public API without requiring a driver allocation', function (): void {
    foreach ([1 => 4500, 2 => 6000, 3 => 7500] as $quantity => $total) {
        requestPublicEstimate($this, $quantity)->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.type', 'non_binding_estimate')
            ->assertJsonPath('data.total_minor', $total)
            ->assertJsonPath('data.reservation_created', false);
    }
});

it('recalculates and includes an eligible preliminary estimate in the request and owner notification', function (): void {
    Mail::fake();
    $this->organisation->forceFill(['contact_email' => 'provider-alerts@example.test'])->save();
    $payload = [
        'channel' => 'direct', 'contact_name' => 'Estimate Guest', 'contact_email' => 'estimate-guest@example.test',
        'contact_phone' => null, 'transport_service_id' => $this->transportService->public_id,
        'journey' => ['collection' => ['postcode' => 'PR1 2AB'], 'delivery' => ['postcode' => 'PR2 6LY']],
        'preferred_date' => now()->addDays(5)->toDateString(), 'preferred_time_window' => null,
        'instructions' => null,
        'collection_access' => ['property_type' => 'house', 'floor_level' => 0, 'stairs' => false, 'lift_available' => false,
            'lift_suitable' => null, 'parking_available' => true, 'walking_distance_metres' => 0],
        'delivery_access' => ['property_type' => 'house', 'floor_level' => 0, 'stairs' => false, 'lift_available' => false,
            'lift_suitable' => null, 'parking_available' => true, 'walking_distance_metres' => 0],
        'items' => [['source' => 'standard', 'item_id' => $this->item->public_id, 'name' => 'Sofa', 'quantity' => 1,
            'measurement_source' => 'catalogue_estimate']],
    ];

    $response = $this->postJson('/api/v1/public/websites/'.$this->hostname.'/quote-requests', $payload)->assertCreated()
        ->assertJsonPath('data.preliminary_estimate.total_minor', 4500);
    $requestId = $response->json('data.id');
    $event = DB::table('outbox_events')->where('event_type', 'website.quote-request.created.v1')->where('aggregate_id', $requestId)->firstOrFail();
    expect(json_decode($event->payload, true)['preliminary_estimate']['total_minor'])->toBe(4500);
    DB::table('outbox_events')->where('id', $event->id)->update(['status' => 'processing', 'attempts' => 1]);
    app(DeliverOutboxEvent::class)->handle($event->id, 1);
    Mail::assertSent(QuoteRequestLeadMail::class, fn (QuoteRequestLeadMail $mail): bool => $mail->hasTo('provider-alerts@example.test') && $mail->details['preliminary_estimate']['total_minor'] === 4500);
});

it('routes local fixed-price estimates to review beyond the configured road-distance limit', function (): void {
    $this->routeDistance = 16094;

    requestPublicEstimate($this)->assertOk()->assertJsonPath('data.available', false)
        ->assertJsonPath('data.manual_review_reasons.0', 'FIXED_PRICE_DISTANCE_LIMIT_EXCEEDED')
        ->assertJsonPath('data.details.route_distance_metres', 16094);
});

it('returns a manual-review result when the routing provider fails', function (): void {
    $this->routingUnavailable = true;

    requestPublicEstimate($this)->assertOk()->assertJsonPath('data.available', false)
        ->assertJsonPath('data.manual_review_reasons.0', 'ROUTING_PROVIDER_UNAVAILABLE')
        ->assertJsonPath('data.reservation_created', false);
});

it('returns a manual-review result when no active suitable vehicle exists', function (): void {
    $this->vehicle->forceFill(['status' => 'maintenance'])->save();

    requestPublicEstimate($this)->assertOk()->assertJsonPath('data.available', false)
        ->assertJsonPath('data.manual_review_reasons.0', 'NO_SUITABLE_VEHICLE')
        ->assertJsonPath('data.reservation_created', false);
});

it('returns a safe unavailable estimate when postcode lookup is offline', function (): void {
    $this->app->instance(PostcodeGeocoder::class, new class implements PostcodeGeocoder
    {
        public function locate(string $postcode, bool $permanent = false): array
        {
            throw new PostcodeLookupUnavailable;
        }
    });

    requestPublicEstimate($this)->assertOk()->assertJsonPath('data.available', false)
        ->assertJsonPath('data.manual_review_reasons.0', 'POSTCODE_LOOKUP_UNAVAILABLE')
        ->assertJsonPath('data.reservation_created', false);
});

it('applies the hourly minimum charge to public estimates', function (): void {
    $hourlyTransportService = TransportService::query()->where('id', '!=', $this->transportService->getKey())->firstOrFail();
    $hourlyService = new OrganisationService;
    $hourlyService->forceFill(['organisation_id' => $this->organisation->getKey(),
        'transport_service_id' => $hourlyTransportService->getKey(), 'is_enabled' => true,
        'website_visible' => true, 'minimum_crew_size' => 1, 'manual_review_required' => false])->save();
    $hourlyCard = new RateCard;
    $hourlyCard->forceFill(['organisation_id' => $this->organisation->getKey(),
        'organisation_service_id' => $hourlyService->getKey(), 'vehicle_type_id' => $this->vehicleType->getKey(),
        'name' => 'Hourly estimate rules', 'is_active' => true, 'created_by' => $this->owner->getKey()])->save();
    $hourlyVersion = new RateCardVersion;
    $hourlyVersion->forceFill(['rate_card_id' => $hourlyCard->getKey(), 'version' => 1,
        'status' => 'published', 'strategy' => 'hourly', 'currency' => 'GBP', 'tax_mode' => 'none',
        'tax_rate_basis_points' => 0, 'components' => [
            'base_charge_minor' => 0, 'hourly_rate_minor' => 6000, 'minimum_duration_minutes' => 120,
            'fixed_max_distance_metres' => 16093], 'minimum_charge_minor' => 12000,
        'effective_from' => now()->subDay(), 'created_by' => $this->owner->getKey(), 'published_at' => now()])->save();

    requestPublicEstimate($this, 1, $hourlyTransportService->public_id)->assertOk()->assertJsonPath('data.available', true)
        ->assertJsonPath('data.total_minor', 12000)
        ->assertJsonPath('data.line_items.0.code', 'time');
});
