<?php

namespace App\Policies;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Models\QuoteRequest;
use App\Models\User;

final class QuoteRequestPolicy
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function viewAny(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.quote-requests.view');
    }

    public function view(User $user, QuoteRequest $request, TenantContext $context): bool
    {
        return (int) $request->provider_organisation_id === (int) $context->organisation->getKey()
            && $this->viewAny($user, $context);
    }
}
