<?php

namespace App\Domains\Organisations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Enums\MembershipStatus;
use App\Models\Organisation;
use App\Models\OrganisationInvitation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RevokeOrganisationInvitation
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(Organisation $organisation, User $actor, OrganisationInvitation $invitation, ?string $correlationId): OrganisationInvitation
    {
        return DB::transaction(function () use ($organisation, $actor, $invitation, $correlationId): OrganisationInvitation {
            $organisation = Organisation::query()->whereKey($organisation->getKey())->lockForUpdate()->firstOrFail();
            $actorMembership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->where('user_id', $actor->getKey())->where('status', MembershipStatus::Active->value)->firstOrFail();
            abort_unless($actorMembership->role()->whereHas('permissions', fn ($query) => $query->where('key', 'organisation.members.invite'))->exists(), 403);
            $invitation = OrganisationInvitation::query()->whereKey($invitation->getKey())->where('organisation_id', $organisation->getKey())->lockForUpdate()->firstOrFail();
            if ($invitation->accepted_at) {
                throw ValidationException::withMessages(['invitation' => 'An accepted invitation cannot be revoked.']);
            }
            if ($invitation->revoked_at) {
                return $invitation;
            }
            $invitation->revoked_at = now();
            $invitation->save();
            $this->audit->handle($organisation->getKey(), $actor->getKey(), 'invitation.revoked', OrganisationInvitation::class, $invitation->public_id, ['revoked_at' => null], ['revoked_at' => $invitation->revoked_at->toISOString()], $correlationId);

            return $invitation->refresh();
        }, 3);
    }
}
