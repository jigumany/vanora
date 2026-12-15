<?php

namespace App\Domains\Routing;

use App\Models\QuoteRouteSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CalculateAndStoreRoute
{
    public function __construct(private readonly RoutingProvider $provider) {}

    public function handle(int $providerOrganisationId, int $quoteRequestId, string $routeKind, RouteRequest $request): QuoteRouteSnapshot
    {
        if (! in_array($routeKind, ['loaded_journey', 'depot_to_collection', 'return_to_depot'], true)) {
            throw ValidationException::withMessages(['route_kind' => 'The requested route kind is not supported.']);
        }
        $exists = DB::table('quote_requests')->where('provider_organisation_id', $providerOrganisationId)->where('id', $quoteRequestId)->exists();
        if (! $exists) {
            abort(404);
        }
        $inputHash = hash('sha256', json_encode([$routeKind, $request->origin, $request->destination, $request->departureAt, $request->assumptions], JSON_THROW_ON_ERROR));
        $connection = DB::connection();
        $lockKey = "vanora-route:{$providerOrganisationId}:{$quoteRequestId}:{$routeKind}:{$inputHash}";
        $connection->select('SELECT pg_advisory_lock(hashtextextended(?, 0))', [$lockKey]);
        try {
            $existing = QuoteRouteSnapshot::query()->where('provider_organisation_id', $providerOrganisationId)->where('quote_request_id', $quoteRequestId)
                ->where('route_kind', $routeKind)->where('input_hash', $inputHash)->latest('created_at')->first();
            if ($existing && (($existing->status === 'calculated' && $existing->expires_at !== null && CarbonImmutable::parse((string) $existing->expires_at)->isFuture())
                || ($existing->status === 'manual_review_required' && $existing->calculated_at !== null && CarbonImmutable::parse((string) $existing->calculated_at)->greaterThan(now()->subMinute())))) {
                return $existing;
            }

            try {
                $result = $this->provider->calculate($request);
                $attributes = ['provider' => $result->provider, 'source' => $result->source, 'status' => $result->status,
                    'distance_metres' => $result->distanceMetres, 'duration_seconds' => $result->durationSeconds,
                    'assumptions' => $result->assumptions, 'provider_reference' => $result->providerReference,
                    'calculated_at' => now(), 'expires_at' => $result->expiresAt];
            } catch (RouteUnavailable) {
                $attributes = ['provider' => (string) config('routing.provider', 'mapbox'), 'source' => 'live_provider',
                    'status' => 'manual_review_required', 'distance_metres' => null, 'duration_seconds' => null,
                    'assumptions' => ['review_reason' => 'ROUTING_PROVIDER_UNAVAILABLE'], 'provider_reference' => null,
                    'calculated_at' => now(), 'expires_at' => null];
            }

            $snapshot = new QuoteRouteSnapshot;
            $snapshot->forceFill(['public_id' => (string) Str::ulid(),
                'provider_organisation_id' => $providerOrganisationId, 'quote_request_id' => $quoteRequestId,
                'route_kind' => $routeKind, 'input_hash' => $inputHash, 'origin' => $request->origin,
                'destination' => $request->destination, ...$attributes]);
            $snapshot->save();

            return $snapshot;
        } finally {
            $connection->select('SELECT pg_advisory_unlock(hashtextextended(?, 0))', [$lockKey]);
        }
    }
}
