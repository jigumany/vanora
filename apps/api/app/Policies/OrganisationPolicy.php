<?php

namespace App\Policies;

use App\Enums\MembershipStatus;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;

class OrganisationPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->hasPlatformPermission($user, 'platform.organisations.view');
    }

    public function platformView(User $user, Organisation $organisation): bool
    {
        return $this->hasPlatformPermission($user, 'platform.organisations.view');
    }

    public function platformReview(User $user, Organisation $organisation): bool
    {
        return $this->hasPlatformPermission($user, 'platform.organisations.review');
    }

    public function platformApprove(User $user, Organisation $organisation): bool
    {
        return $this->hasPlatformPermission($user, 'platform.organisations.approve');
    }

    public function platformSuspend(User $user, Organisation $organisation): bool
    {
        return $this->hasPlatformPermission($user, 'platform.organisations.suspend');
    }

    public function view(User $user, Organisation $organisation, OrganisationMembership $membership): bool
    {
        return $this->allows($user, $organisation, $membership, 'organisation.profile.view');
    }

    public function update(User $user, Organisation $organisation, OrganisationMembership $membership): bool
    {
        return $this->allows($user, $organisation, $membership, 'organisation.profile.update');
    }

    public function submit(User $user, Organisation $organisation, OrganisationMembership $membership): bool
    {
        return $this->allows($user, $organisation, $membership, 'organisation.verification.submit');
    }

    public function membersView(User $user, Organisation $organisation, OrganisationMembership $membership): bool
    {
        return $this->allows($user, $organisation, $membership, 'organisation.members.view');
    }

    public function membersUpdate(User $user, Organisation $organisation, OrganisationMembership $membership): bool
    {
        return $this->allows($user, $organisation, $membership, 'organisation.members.update');
    }

    public function membersRevoke(User $user, Organisation $organisation, OrganisationMembership $membership): bool
    {
        return $this->allows($user, $organisation, $membership, 'organisation.members.revoke');
    }

    public function ownershipTransfer(User $user, Organisation $organisation, OrganisationMembership $membership): bool
    {
        return $this->allows($user, $organisation, $membership, 'organisation.ownership.transfer');
    }

    public function invite(User $user, Organisation $organisation, OrganisationMembership $membership): bool
    {
        return $this->allows($user, $organisation, $membership, 'organisation.members.invite');
    }

    public function auditView(User $user, Organisation $organisation, OrganisationMembership $membership): bool
    {
        return $this->allows($user, $organisation, $membership, 'organisation.audit.view');
    }

    private function allows(User $user, Organisation $organisation, OrganisationMembership $membership, string $permission): bool
    {
        if ($membership->user_id !== $user->getKey()
            || $membership->organisation_id !== $organisation->getKey()
            || $membership->getRawOriginal('status') !== MembershipStatus::Active->value) {
            return false;
        }

        return $membership->role()
            ->where('scope', 'organisation')
            ->whereHas('permissions', fn ($query) => $query->where('key', $permission))
            ->exists();
    }

    private function hasPlatformPermission(User $user, string $permission): bool
    {
        return $user->platformRoles()->where('scope', 'platform')
            ->whereHas('permissions', fn ($query) => $query->where('key', $permission))->exists();
    }
}
