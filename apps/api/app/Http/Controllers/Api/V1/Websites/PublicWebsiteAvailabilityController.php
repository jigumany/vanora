<?php

namespace App\Http\Controllers\Api\V1\Websites;

use App\Domains\Availability\CheckAvailability;
use App\Domains\Availability\ListPublicCollectionCandidates;
use App\Domains\Websites\ResolvePublicWebsiteHost;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PublicWebsiteAvailabilityController
{
    public function candidates(Request $request, string $hostname, ResolvePublicWebsiteHost $hosts, ListPublicCollectionCandidates $candidates): JsonResponse
    {
        $domain = $hosts->handle($hostname);
        $data = $request->validate([
            'transport_service_id' => ['nullable', 'string', 'size:26'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $result = $candidates->handle((int) $domain->organisation_id, $data['transport_service_id'] ?? null, $data['from_date'] ?? null);

        return response()->json(['data' => $result])->header('Cache-Control', 'private, no-store');
    }

    public function check(Request $request, string $hostname, CheckAvailability $availability): JsonResponse
    {
        $domain = app(ResolvePublicWebsiteHost::class)->handle($hostname);
        $data = $request->validate(['starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at']]);
        $start = CarbonImmutable::parse($data['starts_at'])->utc();
        $end = CarbonImmutable::parse($data['ends_at'])->utc();
        abort_if($start->lessThan(now()->utc()), 422, 'Availability can only be checked for a current or future time.');
        abort_if($end->getTimestamp() - $start->getTimestamp() > 14 * 86400, 422, 'Availability can be checked for up to fourteen days.');
        $orgId = (int) $domain->organisation_id;
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();
        $pairs = DB::table('driver_vehicle_authorisations as authorisations')
            ->join('vehicles', 'vehicles.id', '=', 'authorisations.vehicle_id')
            ->join('workforce_profiles', 'workforce_profiles.id', '=', 'authorisations.workforce_profile_id')
            ->join('organisation_memberships', 'organisation_memberships.id', '=', 'workforce_profiles.membership_id')
            ->join('users', 'users.id', '=', 'organisation_memberships.user_id')
            ->where('authorisations.organisation_id', $orgId)->where('authorisations.status', 'active')
            ->where(fn ($query) => $query->whereNull('authorisations.effective_on')->orWhere('authorisations.effective_on', '<=', $startDate))
            ->where(fn ($query) => $query->whereNull('authorisations.expires_on')->orWhere('authorisations.expires_on', '>=', $endDate))
            ->where('vehicles.status', 'active')->where('vehicles.capacity_verified', true)
            ->where('workforce_profiles.status', 'active')->where('workforce_profiles.can_drive', true)->where('workforce_profiles.driving_status', 'verified')
            ->where('organisation_memberships.status', 'active')->where('users.status', 'active')
            ->get(['authorisations.vehicle_id', 'authorisations.workforce_profile_id']);
        foreach ($pairs as $pair) {
            $vehicle = $availability->handle($orgId, 'vehicle', (int) $pair->vehicle_id, $start, $end);
            $driver = $availability->handle($orgId, 'workforce', (int) $pair->workforce_profile_id, $start, $end);
            if ($vehicle['available'] && $driver['available']) {
                return response()->json(['data' => ['available' => true, 'status' => 'available_for_request', 'reservation_created' => false]])
                    ->header('Cache-Control', 'private, no-store');
            }
        }

        return response()->json(['data' => ['available' => false, 'status' => 'operator_confirmation_required', 'reservation_created' => false]])
            ->header('Cache-Control', 'private, no-store');
    }
}
