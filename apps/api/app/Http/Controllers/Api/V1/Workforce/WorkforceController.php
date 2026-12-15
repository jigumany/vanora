<?php

namespace App\Http\Controllers\Api\V1\Workforce;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\WorkforceRequest;
use App\Http\Resources\Workforce\WorkforceResource;
use App\Models\Depot;
use App\Models\OrganisationMembership;
use App\Models\Vehicle;
use App\Models\WorkforceProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WorkforceController extends Controller
{
    public function index(Request $request)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('viewAny', [WorkforceProfile::class, $context]);

        return WorkforceResource::collection($this->query($context)->orderBy('workforce_profiles.id')->paginate(20));
    }

    public function show(Request $request, string $organisation, string $member): WorkforceResource
    {
        $context = $request->attributes->get(TenantContext::class);
        $profile = $this->query($context)->where('workforce_profiles.public_id', $member)->firstOrFail();
        Gate::authorize('view', [$profile, $context]);

        return new WorkforceResource($profile);
    }

    public function store(WorkforceRequest $request, RecordAuditEvent $audit)
    {
        return $this->save($request, $audit, null);
    }

    public function update(WorkforceRequest $request, RecordAuditEvent $audit, string $organisation, string $member)
    {
        return $this->save($request, $audit, $member);
    }

    private function save(WorkforceRequest $request, RecordAuditEvent $audit, ?string $publicId)
    {
        $context = $request->attributes->get(TenantContext::class);
        $profile = DB::transaction(function () use ($request, $audit, $context, $publicId): WorkforceProfile {
            $profile = $publicId === null ? new WorkforceProfile : WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            Gate::authorize($profile->exists ? 'update' : 'create', [$profile->exists ? $profile : WorkforceProfile::class, $context]);
            if ($profile->exists && DB::table('organisation_memberships')->where('id', $profile->membership_id)->where('organisation_id', $context->organisation->getKey())->where('status', 'active')->doesntExist()) {
                throw ValidationException::withMessages(['membership_id' => 'Reactivate the organisation membership before changing the workforce profile.']);
            }
            $data = $request->validated();
            if (! ($data['can_drive'] ?? $profile->can_drive) && ! ($data['can_load'] ?? $profile->can_load)) {
                throw ValidationException::withMessages(['can_load' => 'A workforce profile needs at least one operational capability.']);
            }
            if (array_key_exists('membership_id', $data)) {
                $membership = OrganisationMembership::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $data['membership_id'])->firstOrFail();
                if ($membership->status->value !== 'active') {
                    throw ValidationException::withMessages(['membership_id' => 'The membership must be active.']);
                }
                if ($profile->exists && $profile->membership_id !== $membership->getKey()) {
                    throw ValidationException::withMessages(['membership_id' => 'A workforce profile cannot be transferred to another membership. Create a new profile for the new member.']);
                }
                $data['membership_id'] = $membership->getKey();
            }
            if (array_key_exists('depot_id', $data)) {
                $depot = $data['depot_id'] === null ? null : Depot::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $data['depot_id'])->firstOrFail();
                if ($depot !== null && $depot->status->value !== 'active') {
                    throw ValidationException::withMessages(['depot_id' => 'The depot must be active.']);
                }
                $data['depot_id'] = $depot?->getKey();
            }
            if (array_key_exists('default_vehicle_id', $data)) {
                $vehicle = $data['default_vehicle_id'] === null ? null : Vehicle::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $data['default_vehicle_id'])->firstOrFail();
                if ($vehicle !== null && $vehicle->status !== 'active') {
                    throw ValidationException::withMessages(['default_vehicle_id' => 'The default vehicle must be active.']);
                }
                $data['default_vehicle_id'] = $vehicle?->getKey();
            }
            $before = $profile->exists ? $profile->attributesToArray() : null;
            $profile->forceFill($data + ['organisation_id' => $context->organisation->getKey()])->save();
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), $publicId === null ? 'workforce.created' : 'workforce.updated', WorkforceProfile::class, $profile->public_id, $before, $profile->attributesToArray(), $request->attributes->get('request_id'));

            return $this->query($context)->where('workforce_profiles.id', $profile->getKey())->firstOrFail();
        });

        return (new WorkforceResource($profile))->response()->setStatusCode($publicId === null ? 201 : 200);
    }

    private function query(TenantContext $context)
    {
        return WorkforceProfile::query()->where('workforce_profiles.organisation_id', $context->organisation->getKey())
            ->join('organisation_memberships', 'organisation_memberships.id', '=', 'workforce_profiles.membership_id')
            ->leftJoin('depots', function ($join): void {
                $join->on('depots.id', '=', 'workforce_profiles.depot_id')->on('depots.organisation_id', '=', 'workforce_profiles.organisation_id');
            })
            ->leftJoin('vehicles as default_vehicle', function ($join): void {
                $join->on('default_vehicle.id', '=', 'workforce_profiles.default_vehicle_id')->on('default_vehicle.organisation_id', '=', 'workforce_profiles.organisation_id');
            })
            ->select('workforce_profiles.*', 'organisation_memberships.public_id as membership_public_id', 'depots.public_id as depot_public_id', 'default_vehicle.public_id as default_vehicle_public_id');
    }
}
