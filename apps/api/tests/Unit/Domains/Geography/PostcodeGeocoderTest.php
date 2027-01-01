<?php

use App\Domains\Geography\MapboxPostcodeGeocoder;
use App\Domains\Geography\PostcodeLookupUnavailable;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('uses permanent geocoding only when coordinates will be stored', function (): void {
    config(['services.mapbox.access_token' => 'fixture-token']);
    Http::fake(['https://api.mapbox.com/*' => Http::response(['features' => [[
        'geometry' => ['coordinates' => [-2.7, 53.8]],
    ]]])]);

    expect(app(MapboxPostcodeGeocoder::class)->locate('PR2 6LY'))->toBe(['longitude' => -2.7, 'latitude' => 53.8]);
    expect(app(MapboxPostcodeGeocoder::class)->locate('PR2 6LY', permanent: true))->toBe(['longitude' => -2.7, 'latitude' => 53.8]);

    Http::assertSent(fn ($request): bool => $request['permanent'] === false);
    Http::assertSent(fn ($request): bool => $request['permanent'] === true);
});

it('rejects out-of-range coordinates from the geocoder', function (): void {
    config(['services.mapbox.access_token' => 'fixture-token']);
    Http::fake(['https://api.mapbox.com/*' => Http::response(['features' => [[
        'geometry' => ['coordinates' => [181, 53.8]],
    ]]])]);

    expect(fn () => app(MapboxPostcodeGeocoder::class)->locate('PR2 6LY'))->toThrow(ValidationException::class);
});

it('distinguishes missing credentials and upstream outages from a postcode with no result', function (): void {
    config(['services.mapbox.access_token' => null]);
    expect(fn () => app(MapboxPostcodeGeocoder::class)->locate('PR2 6LY'))->toThrow(PostcodeLookupUnavailable::class);

    config(['services.mapbox.access_token' => 'fixture-token']);
    Http::fake(['https://api.mapbox.com/*' => Http::response(['message' => 'upstream unavailable'], 503)]);
    expect(fn () => app(MapboxPostcodeGeocoder::class)->locate('PR2 6LY'))->toThrow(PostcodeLookupUnavailable::class);
});
