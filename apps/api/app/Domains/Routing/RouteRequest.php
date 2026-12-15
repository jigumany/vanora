<?php

namespace App\Domains\Routing;

use InvalidArgumentException;

final readonly class RouteRequest
{
    /** @param array<string, mixed> $origin @param array<string, mixed> $destination @param array<string, mixed> $assumptions */
    public function __construct(public array $origin, public array $destination, public ?string $departureAt = null, public array $assumptions = [])
    {
        foreach ([$origin, $destination] as $point) {
            if (array_key_exists('longitude', $point) || array_key_exists('latitude', $point)) {
                $this->coordinates($point);
            }
        }
    }

    /** @param array<string, mixed> $point */
    public function hasCoordinates(array $point): bool
    {
        return array_key_exists('longitude', $point) && array_key_exists('latitude', $point);
    }

    /** @param array<string, mixed> $point @return array{longitude:float,latitude:float} */
    public function coordinates(array $point): array
    {
        $longitude = $point['longitude'] ?? null;
        $latitude = $point['latitude'] ?? null;
        if ((! is_int($longitude) && ! is_float($longitude)) || (! is_int($latitude) && ! is_float($latitude))
            || ! is_finite((float) $longitude) || ! is_finite((float) $latitude)
            || $longitude < -180 || $longitude > 180 || $latitude < -90 || $latitude > 90) {
            throw new InvalidArgumentException('Routing requires valid WGS84 coordinates in longitude, latitude order.');
        }

        return ['longitude' => (float) $longitude, 'latitude' => (float) $latitude];
    }
}
