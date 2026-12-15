<?php

namespace App\Domains\AccessControl;

use App\Models\OrganisationMembership;
use App\Models\User;

final class OperationalPermissions
{
    public function organisation(User $user, TenantContext $context, string $permission): bool
    {
        if ($user->getKey() !== $context->user->getKey() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        return OrganisationMembership::query()->whereKey($context->membership->getKey())
            ->where('organisation_id', $context->organisation->getKey())->where('user_id', $user->getKey())
            ->where('status', 'active')->whereHas('user', fn ($query) => $query->where('status', 'active'))
            ->whereHas('organisation', fn ($query) => $query->where('status', 'active'))
            ->whereHas('role', fn ($query) => $query->where('scope', 'organisation')
                ->whereHas('permissions', fn ($query) => $query->where('key', $permission)))->exists();
    }

    public function platform(User $user, string $permission): bool
    {
        return $user->getRawOriginal('status') === 'active' && $user->hasVerifiedEmail()
            && $user->platformRoles()->where('scope', 'platform')
                ->whereHas('permissions', fn ($query) => $query->where('key', $permission))->exists();
    }
}
