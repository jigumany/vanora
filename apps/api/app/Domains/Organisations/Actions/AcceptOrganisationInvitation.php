<?php

namespace App\Domains\Organisations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Identity\Actions\RevokeUserSessions;
use App\Domains\Identity\RequiresMfa;
use App\Enums\MembershipStatus;
use App\Enums\OrganisationStatus;
use App\Enums\UserStatus;
use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\OrganisationInvitation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AcceptOrganisationInvitation
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RequiresMfa $requiresMfa, private readonly RevokeUserSessions $revokeSessions) {}

    public function handle(User $user, string $invitationPublicId, string $token, ?string $correlationId): OrganisationMembership
    {
        $invitationSnapshot = OrganisationInvitation::query()->where('public_id', $invitationPublicId)->firstOrFail();

        return DB::transaction(function () use ($user, $invitationSnapshot, $token, $correlationId): OrganisationMembership {
            $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $organisation = Organisation::query()->whereKey($invitationSnapshot->organisation_id)->lockForUpdate()->firstOrFail();
            $invitation = OrganisationInvitation::query()->whereKey($invitationSnapshot->getKey())->where('organisation_id', $organisation->getKey())->lockForUpdate()->firstOrFail();
            abort_if(OrganisationStatus::tryFrom((string) $organisation->getRawOriginal('status')) !== OrganisationStatus::Active, 404);
            abort_if($invitation->accepted_at || $invitation->revoked_at || $invitation->expires_at->isPast(), 404);
            abort_unless(hash_equals($invitation->token_hash, hash('sha256', $token)), 404);
            abort_unless(UserStatus::tryFrom((string) $user->getRawOriginal('status')) === UserStatus::Active && $user->hasVerifiedEmail(), 403);
            abort_unless(mb_strtolower(trim($user->email)) === mb_strtolower(trim($invitation->email)), 404);

            $inviterMembership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())
                ->where('user_id', $invitation->invited_by)->where('status', MembershipStatus::Active->value)->first();
            abort_unless($inviterMembership && $inviterMembership->role()->whereHas('permissions', fn ($query) => $query->where('key', 'organisation.members.invite'))->exists(), 404);
            $role = AccessRole::query()->where('scope', 'organisation')->whereKey($invitation->role_id)->firstOrFail();
            abort_if($role->key === 'organisation.owner', 403);
            $inviterPermissions = $inviterMembership->role()->firstOrFail()->permissions()->pluck('permissions.id')->all();
            abort_if($role->permissions()->whereNotIn('permissions.id', $inviterPermissions)->exists(), 403);

            $membership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->where('user_id', $user->getKey())->lockForUpdate()->first();
            if ($membership && $membership->getRawOriginal('status') !== MembershipStatus::Revoked->value) {
                throw ValidationException::withMessages(['invitation' => 'An active or suspended membership already exists.']);
            }
            if ($membership) {
                $membership->role_id = $role->getKey();
                $membership->status = MembershipStatus::Active;
                $membership->joined_at = now();
                $membership->invited_by = $invitation->invited_by;
                $membership->save();
            } else {
                $membership = OrganisationMembership::query()->create([
                    'organisation_id' => $organisation->getKey(), 'user_id' => $user->getKey(),
                    'role_id' => $role->getKey(), 'status' => MembershipStatus::Active,
                    'joined_at' => now(), 'invited_by' => $invitation->invited_by,
                ]);
            }
            if ($this->requiresMfa->check($user)) {
                $user->forceFill(['two_factor_version' => (int) $user->two_factor_version + 1])->save();
                $this->revokeSessions->handle($user);
            }
            $invitation->accepted_at = now();
            $invitation->save();
            $this->audit->handle($organisation->getKey(), $user->getKey(), 'invitation.accepted', OrganisationInvitation::class, $invitation->public_id, ['accepted_at' => null], ['accepted_at' => $invitation->accepted_at->toISOString()], $correlationId);
            $this->audit->handle($organisation->getKey(), $user->getKey(), 'membership.created', OrganisationMembership::class, $membership->public_id, null, ['role' => $role->key, 'status' => MembershipStatus::Active->value], $correlationId);

            return $membership->refresh();
        }, 3);
    }
}
