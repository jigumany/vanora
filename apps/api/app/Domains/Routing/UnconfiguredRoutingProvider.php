<?php

namespace App\Domains\Routing;

final class UnconfiguredRoutingProvider implements RoutingProvider
{
    public function calculate(RouteRequest $request): RouteResult
    {
        throw new RouteUnavailable('Road routing is not configured; operator review is required.');
    }
}
