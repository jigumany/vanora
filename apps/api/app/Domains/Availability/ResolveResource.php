<?php

namespace App\Domains\Availability;

use App\Domains\AccessControl\TenantContext;
use App\Models\Depot;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

final class ResolveResource
{
    /** @return array{id: int, status: string, timezone: string} */
    public function handle(TenantContext $context, string $type, string $publicId): array
    {
        $organisationId = $context->organisation->getKey();
        if ($type === 'organisation') {
            abort_unless($publicId === $context->organisation->public_id, 404);

            return ['id' => $organisationId, 'status' => $context->organisation->status->value, 'timezone' => $context->organisation->timezone];
        }
        if ($type === 'depot') {
            $depot = Depot::query()->where('organisation_id', $organisationId)->where('public_id', $publicId)->firstOrFail();
            abort_unless($depot->status->value === 'active', 404);

            return ['id' => $depot->getKey(), 'status' => $depot->status->value, 'timezone' => $depot->timezone];
        }
        if ($type === 'vehicle') {
            $vehicle = Vehicle::query()->where('organisation_id', $organisationId)->where('public_id', $publicId)->firstOrFail();
            abort_unless($vehicle->status === 'active', 404);

            return ['id' => $vehicle->getKey(), 'status' => $vehicle->status, 'timezone' => $context->organisation->timezone];
        }
        if ($type === 'workforce') {
            $row = DB::table('workforce_profiles')->where('organisation_id', $organisationId)->where('public_id', $publicId)->first() ?? abort(404);
            abort_unless($row->status === 'active' && DB::table('organisation_memberships')->join('users', 'users.id', '=', 'organisation_memberships.user_id')->where('organisation_memberships.id', $row->membership_id)->where('organisation_memberships.organisation_id', $organisationId)->where('organisation_memberships.status', 'active')->where('users.status', 'active')->exists(), 404);

            return ['id' => $row->id, 'status' => $row->status, 'timezone' => $context->organisation->timezone];
        }
        abort(404);
    }
}
