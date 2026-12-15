<?php

namespace App\Http\Controllers\Api\V1\Routing;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Routing\RecordManualRoute;
use App\Domains\Routing\RouteRequest;
use App\Enums\DepotStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Routing\RecordManualRouteRequest;
use App\Http\Resources\Routing\QuoteRouteSnapshotResource;
use App\Models\Depot;
use App\Models\Quotation;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManualRouteController extends Controller
{
    public function store(RecordManualRouteRequest $request, string $organisation, string $quoteRequest, RecordManualRoute $record): JsonResponse
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($context instanceof TenantContext, 404);
        Gate::authorize('calculate', [Quotation::class, $context]);

        $quote = QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())
            ->where('public_id', $quoteRequest)->firstOrFail();
        $journey = $quote->getAttribute('journey');
        if (! is_array($journey) || ! is_array($journey['collection'] ?? null) || ! is_array($journey['delivery'] ?? null)) {
            throw ValidationException::withMessages(['journey' => 'The request does not have complete collection and delivery locations.']);
        }

        $routeKind = (string) $request->validated('route_kind');
        $collection = $journey['collection'];
        $delivery = $journey['delivery'];
        if ($routeKind === 'loaded_journey') {
            $origin = $collection;
            $destination = $delivery;
        } else {
            $depot = Depot::query()->where('organisation_id', $context->organisation->getKey())
                ->where('public_id', $request->validated('depot_id'))->where('status', DepotStatus::Active)
                ->select('depots.*')->selectRaw('ST_X(location) AS longitude, ST_Y(location) AS latitude')->firstOrFail();
            if (! is_numeric($depot->longitude) || ! is_numeric($depot->latitude)) {
                throw ValidationException::withMessages(['depot_id' => 'The selected depot has no verified map location for routing.']);
            }
            $depotPoint = ['depot_id' => $depot->public_id, 'address_line_1' => $depot->address_line_1,
                'city' => $depot->city, 'postcode' => $depot->postcode,
                'longitude' => (float) $depot->longitude, 'latitude' => (float) $depot->latitude];
            [$origin, $destination] = $routeKind === 'depot_to_collection'
                ? [$depotPoint, $collection] : [$delivery, $depotPoint];
        }

        $departureAt = $request->validated('departure_at');
        $origin = $this->assertWgs84Point($origin, 'origin');
        $destination = $this->assertWgs84Point($destination, 'destination');
        try {
            $routeRequest = new RouteRequest($origin, $destination, is_string($departureAt) ? $departureAt : null);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['journey' => 'Route locations must use valid WGS84 longitude and latitude coordinates.']);
        }
        $snapshot = $record->handle($context->organisation->getKey(), $quote->getKey(), $routeKind, $routeRequest,
            (int) $request->validated('distance_metres'), (int) $request->validated('duration_seconds'),
            (string) $request->validated('reason'), $context->user,
            is_string($request->attributes->get('request_id')) ? $request->attributes->get('request_id') : null);

        return (new QuoteRouteSnapshotResource($snapshot))->response()
            ->setStatusCode(201)
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** @param array<string, mixed> $point */
    private function assertWgs84Point(array $point, string $field): array
    {
        if (! array_key_exists('longitude', $point) && ! array_key_exists('latitude', $point)) {
            abort_unless(isset($point['postcode']) || isset($point['depot_id']), 422,
                'A postcode-based route endpoint is required when coordinates are unavailable.');

            return $point;
        }
        if (! isset($point['longitude'], $point['latitude']) || ! is_numeric($point['longitude']) || ! is_numeric($point['latitude'])) {
            throw ValidationException::withMessages([$field => 'A verified WGS84 longitude and latitude are required for manual route recording.']);
        }
        $longitude = (float) $point['longitude'];
        $latitude = (float) $point['latitude'];
        if (! is_finite($longitude) || ! is_finite($latitude) || $longitude < -180 || $longitude > 180 || $latitude < -90 || $latitude > 90) {
            throw ValidationException::withMessages([$field => 'Route locations must use valid WGS84 longitude and latitude coordinates.']);
        }
        $point['longitude'] = $longitude;
        $point['latitude'] = $latitude;

        return $point;
    }
}
