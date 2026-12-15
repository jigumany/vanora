<?php

namespace App\Domains\Routing;

interface RoutingProvider
{
    public function calculate(RouteRequest $request): RouteResult;
}
