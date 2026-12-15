<?php

namespace App\Policies;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Models\ServiceArea;
use App\Models\User;

class ServiceAreaPolicy
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function viewAny(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.service-areas.view');
    }

    public function view(User $user, ServiceArea $area, TenantContext $context): bool
    {
        return $area->organisation_id === $context->organisation->getKey() && $this->viewAny($user, $context);
    }

    public function create(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.service-areas.manage');
    }

    public function update(User $user, ServiceArea $area, TenantContext $context): bool
    {
        return $area->organisation_id === $context->organisation->getKey() && $this->create($user, $context);
    }
}
