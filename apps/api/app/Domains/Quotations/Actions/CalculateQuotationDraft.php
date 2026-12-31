<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Capacity\AssessLabour;
use App\Domains\Capacity\InventoryTotals;
use App\Domains\Capacity\RecommendVehicles;
use App\Domains\Pricing\CalculatePrice;
use App\Domains\Pricing\FixedPriceRoadDistancePolicy;
use App\Domains\Pricing\ResolveRateCardVersion;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Domains\Routing\CalculateAndStoreRoute;
use App\Domains\Routing\RouteRequest;
use App\Models\OrganisationService;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\QuoteRouteSnapshot;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class CalculateQuotationDraft
{
    public function __construct(
        private readonly InventoryTotals $totals,
        private readonly RecommendVehicles $recommendVehicles,
        private readonly AssessLabour $assessLabour,
        private readonly CalculateAndStoreRoute $routes,
        private readonly ResolveRateCardVersion $resolveRateCard,
        private readonly CalculatePrice $calculator,
        private readonly FixedPriceRoadDistancePolicy $roadDistancePolicy,
        private readonly QuoteRequestFingerprint $fingerprint,
    ) {}

    /** @return array<string, mixed> */
    public function handle(Quotation $quotation, ?string $selectedVehiclePublicId = null): array
    {
        $request = QuoteRequest::query()->where('id', $quotation->quote_request_id)
            ->where('provider_organisation_id', $quotation->provider_organisation_id)->with('items')->firstOrFail();
        $items = $request->items->map(static fn ($item): array => $item->toArray())->all();
        $requestFingerprint = $this->fingerprint->make($request);
        $journey = $request->journey;
        $journeyOrigin = is_array($journey['collection'] ?? null) ? $journey['collection'] : [];
        $journeyDestination = is_array($journey['delivery'] ?? null) ? $journey['delivery'] : [];
        $totals = $this->totals->calculate($items);
        $service = OrganisationService::query()->where('organisation_id', $quotation->provider_organisation_id)
            ->where('transport_service_id', $request->transport_service_id)->with('transportService')->first();
        $reasons = [];
        if ($totals['uncertainty_indicators'] !== []) {
            $reasons = [...$reasons, ...$totals['uncertainty_indicators']];
        }
        if (! $service || ! $service->is_enabled || ! $service->transportService->is_active) {
            $reasons[] = 'SERVICE_DISABLED';
        }

        $recommendations = ['recommendations' => [], 'rejections' => [], 'rejection_reasons' => [], 'availability_checked' => false];
        if ($service && $service->is_enabled && $request->inventory_confirmed) {
            $recommendations = $this->recommendVehicles->handle(
                $quotation->provider_organisation_id,
                $service->public_id,
                $items,
                true,
                $totals['required_equipment'],
            );
        } elseif (! $request->inventory_confirmed) {
            $reasons[] = 'INVENTORY_NOT_CONFIRMED';
        }

        $capacity = null;
        $vehiclePublicId = $selectedVehiclePublicId;
        $chosen = null;
        if ($selectedVehiclePublicId !== null) {
            if (! $service || ! $request->inventory_confirmed) {
                throw ValidationException::withMessages(['vehicle' => 'An enabled service and confirmed inventory are required for a vehicle assessment.']);
            }
            $chosen = Vehicle::query()->where('organisation_id', $quotation->provider_organisation_id)->where('public_id', $selectedVehiclePublicId)->firstOrFail();
            $capacity = $this->recommendVehicles->handle($quotation->provider_organisation_id, $service->public_id, $items, $request->inventory_confirmed, $totals['required_equipment']);
            $recommendation = collect($capacity['recommendations'])->firstWhere('vehicle_id', $selectedVehiclePublicId);
            if (! $recommendation) {
                $reasons[] = 'SELECTED_VEHICLE_NOT_SUITABLE';
            } else {
                $capacity = $recommendation;
            }
        } elseif ($recommendations['recommendations'] !== []) {
            $capacity = $recommendations['recommendations'][0];
            $vehiclePublicId = $capacity['vehicle_id'];
            $chosen = Vehicle::query()->where('organisation_id', $quotation->provider_organisation_id)->where('public_id', $vehiclePublicId)->first();
        } else {
            $rejections = $recommendations['rejections'] ?? [];
            foreach ($rejections as $rejection) {
                if (($rejection['status'] ?? null) === 'manual_assessment_required') {
                    $reasons = [...$reasons, ...($rejection['reasons'] ?? []), ...($rejection['uncertainty_indicators'] ?? [])];
                }
            }
            $reasons = [...$reasons, ...($recommendations['rejection_reasons'] ?? [])];
        }

        $accessCollection = $request->collection_access ?? [];
        $accessDelivery = $request->delivery_access ?? [];
        $labour = $this->assessLabour->assess($items, (int) ($service->minimum_crew_size ?? 1), $accessCollection, $accessDelivery);
        if ($labour['manual_assessment_required']) {
            $reasons = [...$reasons, ...$labour['reasons']];
        }
        $route = $this->route($quotation, $request);
        if ($route === null) {
            $reasons[] = 'ROUTE_COORDINATES_REQUIRED';
        } elseif ($route->status === 'manual_review_required' || $route->status === 'failed') {
            $reasons[] = 'ROUTING_PROVIDER_UNAVAILABLE';
        }
        $reasons = array_values(array_unique($reasons));

        $pricing = null;
        $pricingInputs = [];
        $rateVersion = null;
        if ($service && $service->is_enabled && $chosen !== null && $capacity !== null
            && in_array(($capacity['status'] ?? null), ['suitable_for_indicative_quotation', 'manual_assessment_required'], true)) {
            if (($capacity['status'] ?? null) === 'manual_assessment_required') {
                $reasons = [...$reasons, ...($capacity['uncertainty_indicators'] ?? [])];
            }
            try {
                $effectiveAt = $request->preferred_date ? $request->preferred_date->copy()->startOfDay()->utc() : now();
                $rateVersion = $this->resolveRateCard->handle($quotation->provider_organisation_id, $service->getKey(), $chosen->vehicle_type_id, $effectiveAt);
                $needsDistance = in_array($rateVersion->strategy, ['distance', 'hybrid'], true);
                $needsTime = in_array($rateVersion->strategy, ['hourly', 'hybrid'], true);
                $fixedDistanceLimit = (int) ($rateVersion->components['fixed_max_distance_metres'] ?? 0);
                if ($needsTime) {
                    // Routing duration is driving time, not chargeable removal labour time.
                    $reasons[] = 'SERVICE_DURATION_REQUIRES_PROVIDER_REVIEW';
                }
                $distanceReviewReason = $this->roadDistancePolicy->reviewReason($rateVersion->strategy, $fixedDistanceLimit, $route?->distance_metres);
                if ($distanceReviewReason !== null) {
                    $reasons[] = $distanceReviewReason;
                } elseif ($needsDistance && ! $route?->distance_metres) {
                    $reasons[] = 'ROUTE_ESTIMATE_UNAVAILABLE';
                } else {
                    $collectionAccess = $request->collection_access;
                    $deliveryAccess = $request->delivery_access;
                    $preferredDate = $request->preferred_date;
                    $businessTimezone = (string) ($quotation->provider?->timezone ?: 'Europe/London');
                    $preferredLocalDate = $preferredDate?->copy()->setTimezone($businessTimezone);
                    $approachRoute = $this->savedRoute($quotation, $request, 'depot_to_collection');
                    $returnRoute = $this->savedRoute($quotation, $request, 'return_to_depot');
                    $inputs = [
                        'assistant_count' => $labour['additional_loading_assistants'],
                        'chargeable_floor_count' => (($collectionAccess['stairs'] ?? false) ? max(1, (int) ($collectionAccess['floor_level'] ?? 1)) : 0)
                            + (($deliveryAccess['stairs'] ?? false) ? max(1, (int) ($deliveryAccess['floor_level'] ?? 1)) : 0),
                        'disassembly_item_count' => array_sum(array_map(static fn (array $item): int => ($item['requires_disassembly'] ?? false) ? (int) ($item['quantity'] ?? 0) : 0, $items)),
                        'difficult_access' => (($collectionAccess['difficult_access'] ?? false) === true) || (($deliveryAccess['difficult_access'] ?? false) === true),
                        'same_day' => $preferredLocalDate !== null && $preferredLocalDate->isSameDay(now($businessTimezone)),
                        'weekend' => $preferredLocalDate !== null && $preferredLocalDate->isWeekend(),
                        'out_of_hours' => $this->isOutOfHours($request->preferred_time_window),
                        'rate_card_version_id' => $rateVersion->getKey(),
                        'eligible_standard_item_count' => array_sum(array_map(
                            static fn (array $item): int => ($item['source'] ?? null) === 'standard' ? (int) ($item['quantity'] ?? 0) : 0,
                            $items,
                        )),
                        'assumptions' => [...$totals['uncertainty_indicators'], 'Resource availability and reservations are not checked in Phase 04.'],
                        'manual_review_reasons' => $reasons,
                    ];
                    if ($chosen->capacity_verified !== true) {
                        $reasons[] = 'VEHICLE_CAPACITY_UNVERIFIED';
                    }
                    if ($service->manual_review_required) {
                        $reasons[] = 'SERVICE_MANUAL_REVIEW_REQUIRED';
                    }
                    if ($service->same_day_accepted === false && $inputs['same_day']) {
                        $reasons[] = 'SAME_DAY_SERVICE_NOT_ACCEPTED';
                    }
                    if ($request->preferred_date !== null) {
                        $noticeMinutes = max(0, (int) $service->minimum_notice_minutes);
                        $maximumAdvance = max(0, (int) $service->maximum_advance_days);
                        $requestedStart = $preferredLocalDate?->copy()->startOfDay();
                        $earliest = now($businessTimezone)->addMinutes($noticeMinutes);
                        $latestDate = now($businessTimezone)->addDays($maximumAdvance)->toDateString();
                        if ($requestedStart !== null && $requestedStart->toDateString() === now($businessTimezone)->toDateString()
                            && $noticeMinutes > 0) {
                            $reasons[] = 'SERVICE_MINIMUM_NOTICE_NOT_MET';
                        }
                        if ($preferredLocalDate !== null && $preferredLocalDate->toDateString() > $latestDate) {
                            $reasons[] = 'SERVICE_MAXIMUM_ADVANCE_EXCEEDED';
                        }
                    }
                    $inputs['manual_review_reasons'] = array_values(array_unique($reasons));
                    if ($needsDistance) {
                        $inputs['distance_metres'] = (int) $route->distance_metres;
                    }
                    if ($needsTime) {
                        $inputs['duration_seconds'] = (int) $route->duration_seconds;
                    }
                    if ($approachRoute?->distance_metres !== null) {
                        $inputs['approach_distance_metres'] = (int) $approachRoute->distance_metres;
                    }
                    if ($returnRoute?->distance_metres !== null) {
                        $inputs['return_distance_metres'] = (int) $returnRoute->distance_metres;
                    }
                    $pricing = $this->calculator->handle([
                        'strategy' => $rateVersion->strategy, 'currency' => $rateVersion->currency,
                        'components' => $rateVersion->components, 'tax' => ['mode' => $rateVersion->tax_mode, 'rate_basis_points' => $rateVersion->tax_rate_basis_points],
                        'minimum_charge_minor' => $rateVersion->minimum_charge_minor,
                    ], $inputs)->toArray();
                    $pricingInputs = $inputs;
                }
            } catch (ValidationException $exception) {
                $reasons[] = 'RATE_CARD_REQUIRED';
                Log::info('Quotation calculation requires pricing review.', ['quotation_id' => $quotation->public_id]);
            }
        } elseif (! $service) {
            $reasons[] = 'SERVICE_DISABLED';
        } elseif ($route === null || ! $route->distance_metres || ! $route->duration_seconds) {
            $reasons[] = 'ROUTE_ESTIMATE_UNAVAILABLE';
        }

        if ($pricing !== null) {
            $pricing['manual_review_reasons'] = array_values(array_unique([...($pricing['manual_review_reasons'] ?? []), ...$reasons]));
        }
        $snapshot = [
            'quote_request' => [
                'public_id' => $request->public_id, 'journey' => [
                    'collection' => $this->customerLocation($journeyOrigin),
                    'delivery' => $this->customerLocation($journeyDestination),
                ],
                'preferred_date' => $request->preferred_date?->toDateString(),
                'preferred_time_window' => $request->preferred_time_window,
            ],
            'request_fingerprint' => $requestFingerprint,
            'inventory' => array_map(static fn (array $item): array => [
                'public_id' => $item['public_id'] ?? null, 'snapshot_code' => $item['snapshot_code'] ?? null,
                'snapshot_name' => $item['snapshot_name'] ?? 'Item', 'snapshot' => $item['snapshot'] ?? [],
                'quantity' => $item['quantity'], 'length_mm' => $item['length_mm'] ?? null,
                'width_mm' => $item['width_mm'] ?? null, 'height_mm' => $item['height_mm'] ?? null,
                'weight_grams' => $item['weight_grams'] ?? null, 'measurement_source' => $item['measurement_source'] ?? null,
                'stackable' => $item['stackable'] ?? null, 'manual_review_required' => $item['manual_review_required'] ?? false,
            ], $items),
            'access' => ['collection' => $accessCollection, 'delivery' => $accessDelivery],
            'inventory_totals' => $totals,
            'vehicle_recommendation' => ['selected_recommendation' => $capacity, 'alternatives' => $recommendations, 'selected_vehicle_id' => $vehiclePublicId, 'availability_checked' => false],
            'capacity' => ['customer_summary' => $capacity ? ['vehicle_type' => $capacity['vehicle_type'] ?? null, 'capacity_utilisation_percent' => $capacity['capacity_utilisation_percent'] ?? null, 'payload_utilisation_percent' => $capacity['payload_utilisation_percent'] ?? null, 'status' => $capacity['status'] ?? null] : null],
            'labour' => $labour,
            'route' => ['snapshot_id' => $route?->public_id, 'status' => $route?->status, 'provider' => $route?->provider, 'source' => $route?->source,
                'distance_metres' => $route?->distance_metres, 'duration_seconds' => $route?->duration_seconds,
                'assumptions' => $route?->assumptions, 'customer_summary' => $route ? ['distance_miles' => round(((int) $route->distance_metres) / 1609.344, 1), 'duration_minutes' => (int) ceil(((int) $route->duration_seconds) / 60)] : null],
            'rate_card_version_id' => $rateVersion?->getKey(),
            'manual_review_reasons' => array_values(array_unique($reasons)),
            'acceptance_allowed' => $pricing !== null && $reasons === [],
            'inventory_confirmed' => $request->inventory_confirmed,
        ];
        $result = ['pricing' => $pricing, 'pricing_inputs' => $pricingInputs,
            'rate_card' => $rateVersion ? ['strategy' => $rateVersion->strategy, 'currency' => $rateVersion->currency,
                'components' => $rateVersion->components, 'tax' => ['mode' => $rateVersion->tax_mode, 'rate_basis_points' => $rateVersion->tax_rate_basis_points],
                'minimum_charge_minor' => $rateVersion->minimum_charge_minor] : null,
            'snapshot' => $snapshot, 'manual_review_reasons' => $snapshot['manual_review_reasons'], 'calculated_at' => now()->toISOString()];
        DB::transaction(function () use ($quotation, $result): void {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['quotation' => 'Only a draft quotation can be recalculated.']);
            }
            $revision = QuotationRevision::query()->where('quotation_id', $locked->getKey())->where('revision_number', $locked->latest_revision)->lockForUpdate()->firstOrFail();
            if ($revision->status !== 'draft') {
                throw ValidationException::withMessages(['quotation' => 'Only the current draft revision can be recalculated.']);
            }
            $snapshot = $revision->snapshot;
            $snapshot['calculation'] = $result;
            $revision->forceFill(['snapshot' => $snapshot])->save();
        });

        return $result;
    }

    private function route(Quotation $quotation, QuoteRequest $request): ?QuoteRouteSnapshot
    {
        $journey = $request->journey;
        $origin = $journey['collection'] ?? null;
        $destination = $journey['delivery'] ?? null;
        if (! is_array($origin) || ! is_array($destination) || ! isset($origin['longitude'], $origin['latitude'], $destination['longitude'], $destination['latitude'])) {
            return null;
        }
        $manual = QuoteRouteSnapshot::query()->where('provider_organisation_id', $quotation->provider_organisation_id)
            ->where('quote_request_id', $request->getKey())->where('route_kind', 'loaded_journey')->where('status', 'manual_verified')
            ->latest('created_at')->get()->first(function (QuoteRouteSnapshot $snapshot) use ($origin, $destination): bool {
                $storedOrigin = $snapshot->getAttribute('origin');
                $storedDestination = $snapshot->getAttribute('destination');

                return is_array($storedOrigin) && is_array($storedDestination)
                    && $storedOrigin === $origin && $storedDestination === $destination;
            });
        if ($manual instanceof QuoteRouteSnapshot) {
            return $manual;
        }

        return $this->routes->handle($quotation->provider_organisation_id, $request->getKey(), 'loaded_journey', new RouteRequest($origin, $destination, $request->preferred_date?->toDateString()));
    }

    private function savedRoute(Quotation $quotation, QuoteRequest $request, string $kind): ?QuoteRouteSnapshot
    {
        $query = QuoteRouteSnapshot::query()->where('provider_organisation_id', $quotation->provider_organisation_id)
            ->where('quote_request_id', $request->getKey())->where('route_kind', $kind)
            ->whereIn('status', ['calculated', 'manual_verified'])
            ->where(fn ($query) => $query->where('status', 'manual_verified')->orWhereNull('expires_at')->orWhere('expires_at', '>', now()));

        return $query->latest('created_at')->first();
    }

    private function isOutOfHours(?string $timeWindow): bool
    {
        if ($timeWindow === null || preg_match('/(?<!\d)(\d{1,2})(?::(\d{2}))?\s*(am|pm)?/i', $timeWindow, $matches) !== 1) {
            return false;
        }
        $hour = (int) $matches[1];
        $minute = isset($matches[2]) ? (int) $matches[2] : 0;
        if (isset($matches[3]) && strtolower($matches[3]) === 'pm' && $hour < 12) {
            $hour += 12;
        }
        if (isset($matches[3]) && strtolower($matches[3]) === 'am' && $hour === 12) {
            $hour = 0;
        }
        if ($hour > 23 || $minute > 59) {
            return false;
        }

        return $hour < 7 || $hour >= 20;
    }

    /** @param array<string, mixed> $location @return array<string, mixed> */
    private function customerLocation(array $location): array
    {
        return array_intersect_key($location, array_flip(['postcode', 'city', 'address_line_1']));
    }
}
