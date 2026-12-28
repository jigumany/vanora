<?php

namespace App\Domains\Identity;

use App\Models\OrganisationMembership;
use App\Models\User;

final class RequiresMfa
{
    public function check(User $user): bool
    {
        if (! config('mfa.enforcement_enabled', true)) {
            return false;
        }

        if ($user->platformRoles()->exists()) {
            return true;
        }

        return OrganisationMembership::query()
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->whereHas('role', fn ($roles) => $roles
                ->whereIn('key', ['organisation.owner', 'organisation.administrator'])
                ->orWhereHas('permissions', fn ($permissions) => $permissions->where('key', 'like', 'organisation.%.manage')))
            ->exists();
    }
}
