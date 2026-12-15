<?php

namespace App\Domains\Routing;

/** Test-only provider that returns only explicitly supplied route fixtures. */
final class DeterministicRoutingProvider implements RoutingProvider
{
    /** @param array<string, array{distance_metres:int,duration_seconds:int,assumptions?:array<string,mixed>}> $fixtures */
    public function __construct(private readonly array $fixtures) {}

    public function calculate(RouteRequest $request): RouteResult
    {
        if (! $request->hasCoordinates($request->origin) || ! $request->hasCoordinates($request->destination)) {
            throw new RouteUnavailable('Coordinates are required for this route fixture.');
        }
        $origin = $request->coordinates($request->origin);
        $destination = $request->coordinates($request->destination);
        $key = implode(',', [$origin['longitude'], $origin['latitude']]).';'.implode(',', [$destination['longitude'], $destination['latitude']]);
        $fixture = $this->fixtures[$key] ?? null;
        if ($fixture === null) {
            throw new RouteUnavailable('No deterministic route fixture matches these endpoints.');
        }
        $distance = $fixture['distance_metres'];
        $duration = $fixture['duration_seconds'];
        $assumptions = $fixture['assumptions'] ?? [];
        if ($distance < 1 || $distance > 100_000_000 || $duration < 1 || $duration > 604_800) {
            throw new RouteUnavailable('The deterministic route fixture is invalid.');
        }

        return new RouteResult('fixture', 'deterministic_fixture', 'calculated', $distance, $duration, $assumptions);
    }
}
