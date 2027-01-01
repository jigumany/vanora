<?php

namespace App\Domains\Geography;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class MapboxPostcodeGeocoder implements PostcodeGeocoder
{
    public function locate(string $postcode, bool $permanent = false): array
    {
        $token = config('services.mapbox.access_token');
        if (! is_string($token) || $token === '') {
            throw new PostcodeLookupUnavailable;
        }

        $normalized = strtoupper(trim(preg_replace('/\s+/', ' ', $postcode) ?? $postcode));
        try {
            $response = Http::connectTimeout(3)->timeout(8)->get(
                rtrim((string) config('services.mapbox.geocoding_url', 'https://api.mapbox.com/search/geocode/v6/forward'), '/'),
                ['q' => $normalized, 'country' => 'gb', 'types' => 'postcode', 'limit' => 1,
                    'permanent' => $permanent, 'access_token' => $token],
            );
        } catch (ConnectionException) {
            throw new PostcodeLookupUnavailable;
        }

        if (! $response->successful() && ($response->serverError() || in_array($response->status(), [401, 403, 429], true))) {
            throw new PostcodeLookupUnavailable;
        }

        $coordinates = $response->json('features.0.geometry.coordinates');
        if (! $response->successful() || ! is_array($coordinates) || count($coordinates) < 2
            || ! is_numeric($coordinates[0]) || ! is_numeric($coordinates[1])
            || (float) $coordinates[0] < -180 || (float) $coordinates[0] > 180
            || (float) $coordinates[1] < -90 || (float) $coordinates[1] > 90) {
            throw ValidationException::withMessages(['postcode' => 'We could not find that UK postcode. Check it and try again.']);
        }

        return ['longitude' => (float) $coordinates[0], 'latitude' => (float) $coordinates[1]];
    }
}
