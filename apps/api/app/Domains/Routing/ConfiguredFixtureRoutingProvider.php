<?php

namespace App\Domains\Routing;

/** Explicitly configured deterministic fixtures for isolated browser acceptance. */
final class ConfiguredFixtureRoutingProvider implements RoutingProvider
{
    private readonly DeterministicRoutingProvider $provider;

    /** @param array<string, array{distance_metres:int,duration_seconds:int,assumptions?:array<string,mixed>}> $fixtures */
    public function __construct(array $fixtures)
    {
        $this->provider = new DeterministicRoutingProvider($fixtures);
    }

    public function calculate(RouteRequest $request): RouteResult
    {
        return $this->provider->calculate($request);
    }
}
