<?php

namespace App\Policies;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Models\User;
use App\Models\WorkforceProfile;

class WorkforceProfilePolicy
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function viewAny(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.workforce.view');
    }

    public function view(User $user, WorkforceProfile $profile, TenantContext $context): bool
    {
        return $profile->organisation_id === $context->organisation->getKey() && $this->viewAny($user, $context);
    }

    public function create(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.workforce.manage');
    }

    public function update(User $user, WorkforceProfile $profile, TenantContext $context): bool
    {
        return $profile->organisation_id === $context->organisation->getKey() && $this->create($user, $context);
    }
}
