<?php

namespace App\Policies;

use App\Domains\AccessControl\OperationalPermissions;
use App\Models\User;
use App\Models\VehicleType;

class VehicleTypePolicy
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function viewAny(User $user): bool
    {
        return $user->getRawOriginal('status') === 'active' && $user->hasVerifiedEmail();
    }

    public function create(User $user): bool
    {
        return $this->permissions->platform($user, 'platform.vehicle-types.manage');
    }

    public function update(User $user, VehicleType $entry): bool
    {
        return $this->create($user);
    }
}
