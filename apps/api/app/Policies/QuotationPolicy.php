<?php

namespace App\Policies;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Models\Quotation;
use App\Models\User;

class QuotationPolicy
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function viewAny(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.quotations.view');
    }

    public function view(User $user, Quotation $quotation, TenantContext $context): bool
    {
        return $quotation->provider_organisation_id === $context->organisation->getKey() && $this->viewAny($user, $context);
    }

    public function create(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.quotations.create');
    }

    public function calculate(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.quotations.calculate');
    }

    public function issue(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.quotations.issue');
    }

    public function revise(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.quotations.revise');
    }

    public function withdraw(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.quotations.withdraw');
    }

    public function override(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.quotations.override');
    }
}
