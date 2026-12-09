<?php

namespace App\Domains\Organisations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Enums\MembershipStatus;
use App\Enums\UserStatus;
use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TransferOrganisationOwnership
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(Organisation $organisation, User $actor, OrganisationMembership $target, ?string $correlationId): OrganisationMembership
    {
        return DB::transaction(function () use ($organisation, $actor, $target, $correlationId): OrganisationMembership {
            $organisation = Organisation::query()->whereKey($organisation->getKey())->lockForUpdate()->firstOrFail();
            $actorMembership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->where('user_id', $actor->getKey())->firstOrFail();
            $memberships = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())
                ->whereIn('id', [$actorMembership->getKey(), $target->getKey()])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actorMembership = $memberships->get($actorMembership->getKey());
            $target = $memberships->get($target->getKey());
            abort_unless($actorMembership && $target && $target->getKey() !== $actorMembership->getKey(), 404);
            abort_unless($actorMembership->role()->value('key') === 'organisation.owner'
                && $actorMembership->getRawOriginal('status') === MembershipStatus::Active->value, 403);
            $targetUser = DB::table('users')->where('id', $target->user_id)->first(['status', 'email_verified_at']);
            if ($target->getRawOriginal('status') !== MembershipStatus::Active->value
                || UserStatus::tryFrom((string) $targetUser?->status) !== UserStatus::Active
                || $targetUser?->email_verified_at === null) {
                throw ValidationException::withMessages(['membership_id' => 'The new owner must be an active, verified member.']);
            }

            $ownerRole = AccessRole::query()->where('scope', 'organisation')->where('key', 'organisation.owner')->firstOrFail();
            $administratorRole = AccessRole::query()->where('scope', 'organisation')->where('key', 'organisation.administrator')->firstOrFail();
            $before = ['from_role' => 'organisation.owner', 'to_role' => $target->role()->value('key')];
            $actorMembership->role_id = $administratorRole->getKey();
            $actorMembership->save();
            $target->role_id = $ownerRole->getKey();
            $target->save();
            $this->audit->handle($organisation->getKey(), $actor->getKey(), 'organisation.ownership.transferred', OrganisationMembership::class, $target->public_id, $before, ['from_role' => 'organisation.administrator', 'to_role' => 'organisation.owner'], $correlationId);

            return $target->refresh();
        }, 3);
    }
}
