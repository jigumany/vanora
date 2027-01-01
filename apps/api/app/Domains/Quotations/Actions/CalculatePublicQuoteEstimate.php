<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Capacity\InventoryTotals;
use App\Domains\Capacity\RecommendVehicles;
use App\Domains\Geography\CoverageCheck;
use App\Domains\Geography\PostcodeGeocoder;
use App\Domains\Geography\PostcodeLookupUnavailable;
use App\Domains\Pricing\CalculatePrice;
use App\Domains\Pricing\FixedPriceRoadDistancePolicy;
use App\Domains\Pricing\ResolveRateCardVersion;
use App\Domains\Routing\RouteRequest;
use App\Domains\Routing\RouteUnavailable;
use App\Domains\Routing\RoutingProvider;
use App\Models\InventoryItem;
use App\Models\InventoryVariant;
use App\Models\OrganisationService;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class CalculatePublicQuoteEstimate
{
    public function __construct(
        private readonly PostcodeGeocoder $geocoder,
        private readonly CoverageCheck $coverage,
        private readonly RoutingProvider $routing,
        private readonly InventoryTotals $totals,
        private readonly RecommendVehicles $vehicles,
        private readonly ResolveRateCardVersion $rateCards,
        private readonly CalculatePrice $prices,
        private readonly FixedPriceRoadDistancePolicy $roadDistancePolicy,
    ) {}

    /** @param list<array{item_id:string,variant_id?:string|null,quantity:int}> $requestedItems @return array<string,mixed> */
    public function handle(int $organisationId, string $servicePublicId, string $collectionPostcode, string $deliveryPostcode, array $requestedItems, ?string $preferredDate = null): array
    {
        $service = OrganisationService::query()->where('organisation_id', $organisationId)
            ->where('is_enabled', true)->where('website_visible', true)
            ->whereHas('transportService', fn ($query) => $query->where('public_id', $servicePublicId)->where('is_active', true))
            ->with('transportService')->first();
        if (! $service || ! $service->transportService->is_active) {
            return $this->unavailable(['SERVICE_DISABLED']);
        }
        if ($service->manual_review_required) {
            return $this->unavailable(['SERVICE_MANUAL_REVIEW_REQUIRED']);
        }

        try {
            $collection = ['postcode' => $this->normalizePostcode($collectionPostcode), ...$this->geocoder->locate($collectionPostcode)];
            $delivery = ['postcode' => $this->normalizePostcode($deliveryPostcode), ...$this->geocoder->locate($deliveryPostcode)];
        } catch (PostcodeLookupUnavailable) {
            return $this->unavailable(['POSTCODE_LOOKUP_UNAVAILABLE']);
        }
        $coverage = $this->coverage->forOrganisation($organisationId, $collection, $delivery);
        if (! $coverage['eligible']) {
            return $this->unavailable(['OUTSIDE_CONFIGURED_COVERAGE']);
        }

        $items = $this->resolveItems($requestedItems);
        $totals = $this->totals->calculate($items);
        $recommendations = $this->vehicles->handle($organisationId, $service->public_id, $items, true, $totals['required_equipment']);
        $recommendation = collect($recommendations['recommendations'])->first();
        if (! is_array($recommendation) || ($recommendation['status'] ?? null) === 'unsuitable') {
            return $this->unavailable(array_values(array_unique($recommendations['rejection_reasons'] ?? ['NO_SUITABLE_VEHICLE'])));
        }

        try {
            $route = $this->routing->calculate(new RouteRequest($collection, $delivery));
        } catch (RouteUnavailable) {
            return $this->unavailable(['ROUTING_PROVIDER_UNAVAILABLE']);
        }

        try {
            $effectiveAt = $preferredDate ? Carbon::parse($preferredDate)->startOfDay() : now();
            $vehicle = Vehicle::query()->where('organisation_id', $organisationId)->where('public_id', $recommendation['vehicle_id'])->first();
            if (! $vehicle) {
                return $this->unavailable(['NO_SUITABLE_VEHICLE']);
            }
            $rate = $this->rateCards->handle($organisationId, $service->getKey(), $vehicle->vehicle_type_id, $effectiveAt);
        } catch (ValidationException) {
            return $this->unavailable(['RATE_CARD_REQUIRED']);
        }
        $fixedDistanceLimit = (int) ($rate->components['fixed_max_distance_metres'] ?? 0);
        $distanceReviewReason = $this->roadDistancePolicy->reviewReason($rate->strategy, $fixedDistanceLimit, $route->distanceMetres);
        if ($distanceReviewReason !== null) {
            return $this->unavailable([$distanceReviewReason], [
                'route_distance_metres' => $route->distanceMetres,
                'fixed_price_distance_limit_metres' => $fixedDistanceLimit,
            ]);
        }
        $needsDistance = in_array($rate->strategy, ['distance', 'hybrid'], true);
        if ($rate->strategy === 'hybrid') {
            return $this->unavailable(['SERVICE_DURATION_REQUIRES_PROVIDER_REVIEW']);
        }
        if ($needsDistance && $route->distanceMetres <= 0) {
            return $this->unavailable(['ROUTE_ESTIMATE_UNAVAILABLE']);
        }

        $pricing = $this->prices->handle([
            'strategy' => $rate->strategy, 'currency' => $rate->currency, 'components' => $rate->components,
            'tax' => ['mode' => $rate->tax_mode, 'rate_basis_points' => $rate->tax_rate_basis_points],
            'minimum_charge_minor' => $rate->minimum_charge_minor,
        ], [
            'distance_metres' => $route->distanceMetres,
            // Route travel time is not the labour time charged by an hourly removal.
            'duration_seconds' => $rate->strategy === 'hourly' ? 0 : $route->durationSeconds,
            'eligible_standard_item_count' => $totals['item_count'], 'rate_card_version_id' => $rate->getKey(),
            'assumptions' => ['This is a non-binding estimate. It does not reserve a vehicle, driver, or collection time.'],
            'manual_review_reasons' => $recommendation['uncertainty_indicators'] ?? [],
        ])->toArray();

        return ['available' => true, 'type' => 'non_binding_estimate', 'currency' => $pricing['currency'],
            'total_minor' => $pricing['total_minor'], 'line_items' => $pricing['lines'],
            'journey' => ['collection_postcode' => $collection['postcode'], 'delivery_postcode' => $delivery['postcode'],
                'distance_metres' => $route->distanceMetres, 'duration_seconds' => $route->durationSeconds],
            'inventory' => array_map(static fn (array $item): array => ['name' => $item['name'], 'quantity' => $item['quantity']], $items),
            'vehicle_category' => $recommendation['vehicle_type'] ?? null,
            'assumptions' => [...$pricing['assumptions'], 'Vehicle fit is indicative and operational availability is not checked.',
                ...($rate->strategy === 'hourly' ? ['Hourly work is shown at the configured minimum charge; actual labour time can increase the final price.'] : [])],
            'manual_review_reasons' => $pricing['manual_review_reasons'], 'rate_card_version' => $rate->version,
            'reservation_created' => false];
    }

    /** @param list<array{item_id:string,variant_id?:string|null,quantity:int}> $requestedItems @return list<array<string,mixed>> */
    private function resolveItems(array $requestedItems): array
    {
        $items = [];
        foreach ($requestedItems as $requested) {
            $item = InventoryItem::query()->where('public_id', $requested['item_id'])->where('is_active', true)->where('prohibited_goods', false)->first();
            if (! $item) {
                throw ValidationException::withMessages(['items' => 'One selected catalogue item is no longer available. Refresh the catalogue and try again.']);
            }
            $variant = null;
            if (! empty($requested['variant_id'])) {
                $variant = InventoryVariant::query()->where('public_id', $requested['variant_id'])->where('inventory_item_id', $item->getKey())->where('is_active', true)->first();
                if (! $variant) {
                    throw ValidationException::withMessages(['items' => 'One selected item size is no longer available. Refresh the catalogue and try again.']);
                }
            }
            $items[] = ['name' => $variant->name ?? $item->name, 'source' => 'standard', 'quantity' => $requested['quantity'],
                'length_mm' => $variant->length_mm ?? $item->length_mm, 'width_mm' => $variant->width_mm ?? $item->width_mm,
                'height_mm' => $variant->height_mm ?? $item->height_mm, 'weight_grams' => $variant->weight_grams ?? $item->weight_grams,
                'measurement_source' => 'catalogue_estimate', 'stackable' => $item->stackable, 'fragile' => $item->fragile,
                'handling_requirements' => $item->handling_requirements, 'required_equipment' => $item->required_equipment,
                'snapshot' => ['crew_required' => $item->crew_required, 'permitted_orientations' => $item->permitted_orientations,
                    'required_equipment' => $item->required_equipment, 'measurement_source' => 'catalogue_estimate']];
        }

        return $items;
    }

    private function normalizePostcode(string $postcode): string
    {
        return strtoupper(trim(preg_replace('/\s+/', ' ', $postcode) ?? $postcode));
    }

    /** @param list<string> $reasons @param array<string,mixed> $details @return array<string,mixed> */
    private function unavailable(array $reasons, array $details = []): array
    {
        return ['available' => false, 'type' => 'non_binding_estimate', 'currency' => 'GBP', 'total_minor' => null,
            'line_items' => [], 'manual_review_reasons' => $reasons, 'details' => $details, 'reservation_created' => false];
    }
}
