<?php

namespace App\Domains\Routing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class MapboxRoutingProvider implements RoutingProvider
{
    public function calculate(RouteRequest $request): RouteResult
    {
        $token = config('services.mapbox.access_token');
        if (! is_string($token) || $token === '') {
            throw new RouteUnavailable('Road routing is not configured; operator review is required.');
        }
        if (! $request->hasCoordinates($request->origin) || ! $request->hasCoordinates($request->destination)) {
            throw new RouteUnavailable('Coordinates are unavailable for road routing; operator review is required.');
        }
        $origin = $request->coordinates($request->origin);
        $destination = $request->coordinates($request->destination);
        $coordinates = implode(',', [$origin['longitude'], $origin['latitude']]).';'.implode(',', [$destination['longitude'], $destination['latitude']]);
        $url = rtrim((string) config('services.mapbox.directions_url', 'https://api.mapbox.com/directions/v5/mapbox/driving'), '/').'/'.$coordinates;
        $response = null;
        $attempts = min(3, max(1, (int) config('routing.max_attempts', 2)));
        $timeout = min(15, max(1, (int) config('routing.timeout_seconds', 8)));
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            try {
                $response = Http::connectTimeout(min(3, $timeout))->timeout($timeout)->get($url, [
                    'access_token' => $token, 'overview' => 'false', 'steps' => 'false', 'alternatives' => 'false',
                ]);
                if ($response->successful()) {
                    break;
                }
                if (! $response->serverError() || $attempt === $attempts - 1) {
                    throw new RouteUnavailable('The road routing provider returned an unavailable response.');
                }
            } catch (ConnectionException) {
                // Never attach the transport exception: its URL contains the provider credential.
                if ($attempt === $attempts - 1) {
                    throw new RouteUnavailable('Road routing timed out or could not be reached.');
                }
            }
        }
        $route = $response?->json('routes.0');
        $distance = is_array($route) ? $route['distance'] ?? null : null;
        $duration = is_array($route) ? $route['duration'] ?? null : null;
        if ((! is_int($distance) && ! is_float($distance)) || (! is_int($duration) && ! is_float($duration))
            || ! is_finite((float) $distance) || ! is_finite((float) $duration)
            || $distance <= 0 || $distance > 100_000_000 || $duration <= 0 || $duration > 604_800) {
            throw new RouteUnavailable('The road routing provider returned invalid route measurements.');
        }

        return new RouteResult('mapbox', 'live_provider', 'calculated', (int) round($distance), (int) round($duration),
            ['profile' => 'driving', 'departure_at' => $request->departureAt, 'geometry_stored' => false], null,
            new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC')));
    }
}
