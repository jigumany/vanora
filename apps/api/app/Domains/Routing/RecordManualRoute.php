<?php

namespace App\Domains\Routing;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\QuoteRouteSnapshot;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordManualRoute
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** Operator authorization must be enforced by the calling policy/controller. */
    public function handle(int $providerOrganisationId, int $quoteRequestId, string $routeKind, RouteRequest $request, int $distanceMetres, int $durationSeconds, string $reason, User $actor, ?string $correlationId): QuoteRouteSnapshot
    {
        if (! in_array($routeKind, ['loaded_journey', 'depot_to_collection', 'return_to_depot'], true)) {
            throw ValidationException::withMessages(['route_kind' => 'The requested route kind is not supported.']);
        }
        if ($distanceMetres < 1 || $durationSeconds < 1 || $distanceMetres > 100_000_000 || $durationSeconds > 604_800) {
            throw ValidationException::withMessages(['distance_metres' => 'Manual road measurements are outside the supported range.']);
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'A manual route reason of up to 500 characters is required.']);
        }
        if (! DB::table('quote_requests')->where('provider_organisation_id', $providerOrganisationId)->where('id', $quoteRequestId)->exists()) {
            abort(404);
        }
        $hash = hash('sha256', json_encode([$routeKind, $request->origin, $request->destination, $request->departureAt,
            'manual', $distanceMetres, $durationSeconds, $reason], JSON_THROW_ON_ERROR));
        $where = [
            'provider_organisation_id' => $providerOrganisationId, 'quote_request_id' => $quoteRequestId,
            'route_kind' => $routeKind, 'input_hash' => $hash,
        ];
        $existing = QuoteRouteSnapshot::query()->where($where)->first();
        if ($existing) {
            return $existing;
        }
        $snapshot = new QuoteRouteSnapshot;
        $snapshot->forceFill([...$where, 'public_id' => (string) Str::ulid(), 'origin' => $request->origin, 'destination' => $request->destination,
            'provider' => 'manual', 'source' => 'manual_operator', 'status' => 'manual_verified',
            'distance_metres' => $distanceMetres, 'duration_seconds' => $durationSeconds,
            'assumptions' => ['operator_reason' => $reason, ...$request->assumptions],
            'calculated_at' => now(), 'expires_at' => null]);
        try {
            return DB::transaction(function () use ($snapshot, $providerOrganisationId, $actor, $correlationId, $reason, $routeKind, $distanceMetres, $durationSeconds): QuoteRouteSnapshot {
                $snapshot->save();
                $this->audit->handle($providerOrganisationId, $actor->getKey(), 'quote.route.manually_recorded', QuoteRouteSnapshot::class,
                    $snapshot->public_id, null, ['route_kind' => $routeKind, 'source' => 'manual_operator', 'status' => 'manual_verified',
                        'distance_metres' => $distanceMetres, 'duration_seconds' => $durationSeconds], $correlationId, $reason);

                return $snapshot;
            });
        } catch (QueryException $exception) {
            $existing = QuoteRouteSnapshot::query()->where($where)->first();
            if ($existing) {
                return $existing;
            }
            throw $exception;
        }
    }
}
