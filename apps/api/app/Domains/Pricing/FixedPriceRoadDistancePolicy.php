<?php

namespace App\Domains\Pricing;

/** Keeps a fixed-price road limit independent from geographic service coverage. */
final class FixedPriceRoadDistancePolicy
{
    public function reviewReason(string $strategy, int $maximumDistanceMetres, ?int $routeDistanceMetres): ?string
    {
        if ($strategy !== 'fixed' || $maximumDistanceMetres <= 0) {
            return null;
        }
        if ($routeDistanceMetres === null || $routeDistanceMetres <= 0) {
            return 'ROUTE_ESTIMATE_UNAVAILABLE';
        }

        return $routeDistanceMetres > $maximumDistanceMetres ? 'FIXED_PRICE_DISTANCE_LIMIT_EXCEEDED' : null;
    }
}
