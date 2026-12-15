<?php

namespace App\Policies;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Models\User;
use App\Models\Vehicle;

class VehiclePolicy
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function viewAny(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.vehicles.view');
    }

    public function view(User $user, Vehicle $vehicle, TenantContext $context): bool
    {
        return $vehicle->organisation_id === $context->organisation->getKey() && $this->viewAny($user, $context);
    }

    public function create(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.vehicles.manage');
    }

    public function update(User $user, Vehicle $vehicle, TenantContext $context): bool
    {
        return $vehicle->organisation_id === $context->organisation->getKey() && $this->create($user, $context);
    }
}
