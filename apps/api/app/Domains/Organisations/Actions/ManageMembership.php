<?php

namespace App\Domains\Organisations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Identity\Actions\RevokeUserSessions;
use App\Domains\Identity\RequiresMfa;
use App\Enums\MembershipStatus;
use App\Enums\UserStatus;
use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageMembership
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RequiresMfa $requiresMfa, private readonly RevokeUserSessions $revokeSessions) {}

    public function handle(Organisation $organisation, User $actor, OrganisationMembership $target, string $operation, ?string $roleKey, ?string $correlationId): OrganisationMembership
    {
        return DB::transaction(function () use ($organisation, $actor, $target, $operation, $roleKey, $correlationId): OrganisationMembership {
            $lockedOrganisation = Organisation::query()->whereKey($organisation->getKey())->lockForUpdate()->firstOrFail();
            $membership = OrganisationMembership::query()->whereKey($target->getKey())->where('organisation_id', $lockedOrganisation->getKey())->lockForUpdate()->firstOrFail();
            $before = ['role' => $membership->role()->value('key'), 'status' => (string) $membership->getRawOriginal('status')];
            $targetUser = User::query()->whereKey($membership->user_id)->lockForUpdate()->firstOrFail();
            $wasPrivileged = $this->requiresMfa->check($targetUser);
            $actorMembership = OrganisationMembership::query()->where('organisation_id', $lockedOrganisation->getKey())->where('user_id', $actor->getKey())->where('status', MembershipStatus::Active->value)->firstOrFail();

            if ($operation !== 'leave') {
                $this->assertMayManage($actorMembership, $membership, $operation, $roleKey);
            } elseif ($membership->user_id !== $actor->getKey()) {
                abort(403);
            }

            if ($operation === 'role') {
                $role = AccessRole::query()->where('scope', 'organisation')->where('key', $roleKey)->firstOrFail();
                if ($role->key === 'organisation.owner' && $actorMembership->getKey() !== $membership->getKey()) {
                    abort(403);
                }
                if ($membership->role()->value('key') === 'organisation.owner' && $role->key !== 'organisation.owner') {
                    $this->ensureAnotherActiveOwner($lockedOrganisation, $membership);
                }
                $membership->role_id = $role->getKey();
            } else {
                $newStatus = match ($operation) {
                    'suspend' => MembershipStatus::Suspended,
                    'reactivate' => MembershipStatus::Active,
                    'revoke', 'leave' => MembershipStatus::Revoked,
                    default => throw new \InvalidArgumentException('Unsupported membership operation.'),
                };
                if ($membership->role()->value('key') === 'organisation.owner' && $newStatus !== MembershipStatus::Active) {
                    $this->ensureAnotherActiveOwner($lockedOrganisation, $membership);
                }
                $membership->status = $newStatus;
            }
            $membership->save();
            if ($wasPrivileged || $this->requiresMfa->check($targetUser)) {
                $targetUser->forceFill(['two_factor_version' => (int) $targetUser->two_factor_version + 1])->save();
                $this->revokeSessions->handle($targetUser);
            }

            $this->audit->handle(
                $lockedOrganisation->getKey(), $actor->getKey(), 'membership.'.$operation,
                OrganisationMembership::class, $membership->public_id, $before,
                ['role' => $membership->role()->value('key'), 'status' => (string) $membership->getRawOriginal('status')],
                $correlationId,
            );

            return $membership->refresh();
        }, 3);
    }

    private function assertMayManage(OrganisationMembership $actorMembership, OrganisationMembership $target, string $operation, ?string $roleKey): void
    {
        $permission = $operation === 'revoke' ? 'organisation.members.revoke' : 'organisation.members.update';
        abort_unless($actorMembership->role()->where('scope', 'organisation')->whereHas('permissions', fn ($query) => $query->where('key', $permission))->exists(), 403);

        if ($operation === 'role') {
            if ($roleKey === 'organisation.owner') {
                abort_unless($actorMembership->getKey() === $target->getKey(), 403);
            }
            $targetRole = AccessRole::query()->where('scope', 'organisation')->where('key', $roleKey)->firstOrFail();
            $actorPermissionIds = $actorMembership->role()->firstOrFail()->permissions()->pluck('permissions.id')->all();
            $unauthorizedPermission = $targetRole->permissions()->whereNotIn('permissions.id', $actorPermissionIds)->exists();
            abort_if($unauthorizedPermission, 403);
        }
    }

    private function ensureAnotherActiveOwner(Organisation $organisation, OrganisationMembership $changing): void
    {
        $remaining = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())
            ->where('status', MembershipStatus::Active->value)
            ->where('role_id', AccessRole::query()->where('key', 'organisation.owner')->value('id'))
            ->whereKeyNot($changing->getKey())
            ->whereHas('user', fn ($query) => $query->where('status', UserStatus::Active->value))
            ->exists();

        if (! $remaining) {
            throw ValidationException::withMessages(['membership' => 'The organisation must retain an active owner.']);
        }
    }
}
