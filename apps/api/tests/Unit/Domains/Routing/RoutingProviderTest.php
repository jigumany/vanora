<?php

use App\Domains\Routing\DeterministicRoutingProvider;
use App\Domains\Routing\MapboxRoutingProvider;
use App\Domains\Routing\RouteRequest;
use App\Domains\Routing\RouteUnavailable;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

it('validates longitude latitude coordinate ranges before routing', function (): void {
    expect(fn () => new RouteRequest(['longitude' => 181, 'latitude' => 51], ['longitude' => -2, 'latitude' => 53]))
        ->toThrow(InvalidArgumentException::class);
});

it('returns only explicit deterministic routing fixtures', function (): void {
    $request = new RouteRequest(['longitude' => -2.1, 'latitude' => 53.7], ['longitude' => -2.2, 'latitude' => 53.8]);
    $provider = new DeterministicRoutingProvider(['-2.1,53.7;-2.2,53.8' => ['distance_metres' => 12000, 'duration_seconds' => 1500]]);
    expect($provider->calculate($request)->distanceMetres)->toBe(12000)
        ->and($provider->calculate($request)->source)->toBe('deterministic_fixture');
    expect(fn () => (new DeterministicRoutingProvider([]))->calculate($request))->toThrow(RouteUnavailable::class);
});

it('validates and rounds the production provider route measurements without persisting geometry', function (): void {
    config(['services.mapbox.access_token' => 'fixture-token', 'routing.timeout_seconds' => 2, 'routing.max_attempts' => 1]);
    Http::fake(['https://api.mapbox.com/*' => Http::response(['routes' => [['distance' => 1234.6, 'duration' => 99.5]]])]);
    $route = app(MapboxRoutingProvider::class)->calculate(new RouteRequest(
        ['longitude' => -2.1, 'latitude' => 53.7], ['longitude' => -2.2, 'latitude' => 53.8],
    ));
    expect($route->distanceMetres)->toBe(1235)
        ->and($route->durationSeconds)->toBe(100)
        ->and($route->assumptions['geometry_stored'])->toBeFalse();
});

it('fails safely when routing credentials or valid routes are unavailable', function (): void {
    config(['services.mapbox.access_token' => null]);
    $request = new RouteRequest(['longitude' => -2.1, 'latitude' => 53.7], ['longitude' => -2.2, 'latitude' => 53.8]);
    expect(fn () => app(MapboxRoutingProvider::class)->calculate($request))->toThrow(RouteUnavailable::class);
    config(['services.mapbox.access_token' => 'fixture-token', 'routing.max_attempts' => 1]);
    Http::fake(['https://api.mapbox.com/*' => Http::response(['routes' => [['distance' => -1, 'duration' => 0]]])]);
    expect(fn () => app(MapboxRoutingProvider::class)->calculate($request))->toThrow(RouteUnavailable::class);
});
