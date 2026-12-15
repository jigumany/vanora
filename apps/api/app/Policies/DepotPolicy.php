<?php

namespace App\Policies;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Models\Depot;
use App\Models\User;

class DepotPolicy
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function viewAny(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.depots.view');
    }

    public function view(User $user, Depot $depot, TenantContext $context): bool
    {
        return $depot->organisation_id === $context->organisation->getKey() && $this->viewAny($user, $context);
    }

    public function create(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.depots.manage');
    }

    public function update(User $user, Depot $depot, TenantContext $context): bool
    {
        return $depot->organisation_id === $context->organisation->getKey() && $this->create($user, $context);
    }
}
