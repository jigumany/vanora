<?php

namespace App\Policies;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Models\OrganisationService;
use App\Models\User;

class OrganisationServicePolicy
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function viewAny(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.services.view');
    }

    public function view(User $user, OrganisationService $service, TenantContext $context): bool
    {
        return $service->organisation_id === $context->organisation->getKey() && $this->viewAny($user, $context);
    }

    public function create(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.services.manage');
    }

    public function update(User $user, OrganisationService $service, TenantContext $context): bool
    {
        return $service->organisation_id === $context->organisation->getKey() && $this->create($user, $context);
    }
}
