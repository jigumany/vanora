<?php

namespace App\Domains\Platform\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Identity\Actions\RevokeUserSessions;
use App\Enums\MembershipStatus;
use App\Enums\UserStatus;
use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChangeUserStatus
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RevokeUserSessions $revokeSessions) {}

    public function suspend(User $actor, string $userPublicId, string $reason, ?string $correlationId): User
    {
        return DB::transaction(function () use ($actor, $userPublicId, $reason, $correlationId): User {
            $user = User::query()->where('public_id', $userPublicId)->lockForUpdate()->firstOrFail();
            abort_if($actor->is($user), 422, 'Use account security settings to end your own sessions.');
            if (UserStatus::tryFrom((string) $user->getRawOriginal('status')) === UserStatus::Suspended) {
                return $user;
            }

            $ownerRoleId = AccessRole::query()->where('key', 'organisation.owner')->value('id');
            $organisationIds = DB::table('organisation_memberships')->join('organisations', 'organisations.id', '=', 'organisation_memberships.organisation_id')
                ->where('organisation_memberships.user_id', $user->getKey())->where('organisation_memberships.role_id', $ownerRoleId)
                ->where('organisation_memberships.status', MembershipStatus::Active->value)
                ->orderBy('organisations.id')->pluck('organisations.id')->unique()->values();
            $organisations = Organisation::query()->whereIn('id', $organisationIds)->orderBy('id')->lockForUpdate()->get();

            foreach ($organisations as $organisation) {
                $hasOtherUsableOwner = DB::table('organisation_memberships')->join('users', 'users.id', '=', 'organisation_memberships.user_id')
                    ->where('organisation_memberships.organisation_id', $organisation->getKey())
                    ->where('organisation_memberships.role_id', $ownerRoleId)->where('organisation_memberships.status', MembershipStatus::Active->value)
                    ->where('users.status', UserStatus::Active->value)->where('users.id', '<>', $user->getKey())->exists();
                if (! $hasOtherUsableOwner) {
                    throw ValidationException::withMessages(['user' => 'Transfer or share ownership before suspending the organisation’s last active owner.']);
                }
            }

            $before = ['status' => $user->getRawOriginal('status')];
            $user->forceFill(['status' => UserStatus::Suspended])->save();
            $this->revokeSessions->handle($user);
            $this->audit->handle(null, $actor->getKey(), 'platform.user.suspended', User::class, $user->public_id, $before, ['status' => UserStatus::Suspended->value], $correlationId, $reason);

            return $user->refresh();
        }, 3);
    }

    public function reactivate(User $actor, string $userPublicId, string $reason, ?string $correlationId): User
    {
        return DB::transaction(function () use ($actor, $userPublicId, $reason, $correlationId): User {
            $user = User::query()->where('public_id', $userPublicId)->lockForUpdate()->firstOrFail();
            abort_if($actor->is($user), 422);
            if (UserStatus::tryFrom((string) $user->getRawOriginal('status')) === UserStatus::Active) {
                return $user;
            }
            $before = ['status' => $user->getRawOriginal('status')];
            $user->forceFill(['status' => UserStatus::Active])->save();
            $this->audit->handle(null, $actor->getKey(), 'platform.user.reactivated', User::class, $user->public_id, $before, ['status' => UserStatus::Active->value], $correlationId, $reason);

            return $user->refresh();
        }, 3);
    }
}
