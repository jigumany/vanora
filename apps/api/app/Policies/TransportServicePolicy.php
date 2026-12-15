<?php

namespace App\Policies;

use App\Domains\AccessControl\OperationalPermissions;
use App\Models\TransportService;
use App\Models\User;

class TransportServicePolicy
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function viewAny(User $user): bool
    {
        return $user->getRawOriginal('status') === 'active' && $user->hasVerifiedEmail();
    }

    public function create(User $user): bool
    {
        return $this->permissions->platform($user, 'platform.services.manage');
    }

    public function update(User $user, TransportService $entry): bool
    {
        return $this->create($user);
    }
}
