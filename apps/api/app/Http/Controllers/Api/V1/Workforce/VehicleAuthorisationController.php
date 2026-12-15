<?php

namespace App\Http\Controllers\Api\V1\Workforce;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\VehicleAuthorisationsRequest;
use App\Models\Vehicle;
use App\Models\WorkforceProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class VehicleAuthorisationController extends Controller
{
    public function index(Request $request, string $organisation, string $member)
    {
        $context = $request->attributes->get(TenantContext::class);
        $profile = WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $member)->firstOrFail();
        Gate::authorize('view', [$profile, $context]);

        return response()->json(['data' => DB::table('driver_vehicle_authorisations as authorisations')
            ->join('vehicles', function ($join): void {
                $join->on('vehicles.id', '=', 'authorisations.vehicle_id')->on('vehicles.organisation_id', '=', 'authorisations.organisation_id');
            })
            ->where('authorisations.organisation_id', $context->organisation->getKey())->where('authorisations.workforce_profile_id', $profile->getKey())
            ->where('authorisations.status', 'active')->orderBy('vehicles.registration_number')
            ->get(['vehicles.public_id as id', 'vehicles.registration_number', 'authorisations.effective_on', 'authorisations.expires_on'])]);
    }

    public function replace(VehicleAuthorisationsRequest $request, RecordAuditEvent $audit, string $organisation, string $member)
    {
        $context = $request->attributes->get(TenantContext::class);

        return DB::transaction(function () use ($request, $audit, $context, $member) {
            $profile = WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $member)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', [$profile, $context]);
            if (! $profile->can_drive || $profile->status !== 'active' || $profile->driving_status !== 'verified') {
                throw ValidationException::withMessages(['member' => 'The workforce member is not an active verified driver.']);
            }
            $membershipActive = DB::table('organisation_memberships')->join('users', 'users.id', '=', 'organisation_memberships.user_id')
                ->where('organisation_memberships.id', $profile->membership_id)->where('organisation_memberships.organisation_id', $context->organisation->getKey())
                ->where('organisation_memberships.status', 'active')->where('users.status', 'active')->exists();
            if (! $membershipActive) {
                throw ValidationException::withMessages(['member' => 'The driver membership must be active.']);
            }
            $before = DB::table('driver_vehicle_authorisations')->where('organisation_id', $context->organisation->getKey())->where('workforce_profile_id', $profile->getKey())->pluck('vehicle_id')->all();
            $ids = [];
            foreach ($request->validated()['vehicles'] as $item) {
                $vehicle = Vehicle::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $item['id'])->firstOrFail();
                if ($vehicle->status !== 'active') {
                    throw ValidationException::withMessages(['vehicles' => 'Only active vehicles may be authorised.']);
                }
                if (isset($item['effective_on'], $item['expires_on']) && $item['expires_on'] < $item['effective_on']) {
                    throw ValidationException::withMessages(['vehicles' => 'Authorisation expiry precedes its start.']);
                }
                DB::table('driver_vehicle_authorisations')->updateOrInsert(
                    ['organisation_id' => $context->organisation->getKey(), 'workforce_profile_id' => $profile->getKey(), 'vehicle_id' => $vehicle->getKey()],
                    ['status' => 'active', 'effective_on' => $item['effective_on'] ?? null, 'expires_on' => $item['expires_on'] ?? null, 'authorised_by' => $context->user->getKey(), 'updated_at' => now(), 'created_at' => now()]
                );
                $ids[] = $vehicle->getKey();
            }
            DB::table('driver_vehicle_authorisations')->where('organisation_id', $context->organisation->getKey())->where('workforce_profile_id', $profile->getKey())->whereNotIn('vehicle_id', $ids)->update(['status' => 'revoked', 'updated_at' => now()]);
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'driver-vehicle-authorisations.changed', WorkforceProfile::class, $profile->public_id, ['vehicle_ids' => $before], ['vehicle_ids' => $ids], $request->attributes->get('request_id'));

            return response()->json(['vehicle_ids' => Vehicle::query()->where('organisation_id', $context->organisation->getKey())->whereIn('id', $ids)->pluck('public_id')]);
        });
    }
}
