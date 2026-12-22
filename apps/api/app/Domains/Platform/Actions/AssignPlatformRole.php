<?php

namespace App\Domains\Platform\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Identity\Actions\RevokeUserSessions;
use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssignPlatformRole
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RevokeUserSessions $revokeSessions) {}

    public function handle(User $actor, string $userPublicId, string $roleKey, ?string $correlationId): User
    {
        return DB::transaction(function () use ($actor, $userPublicId, $roleKey, $correlationId): User {
            $role = AccessRole::query()->where('scope', 'platform')->where('key', $roleKey)->firstOrFail();
            abort_unless($actor->platformRoles()->where('key', 'platform.super_administrator')->exists(), 403);
            $user = User::query()->where('public_id', $userPublicId)->lockForUpdate()->firstOrFail();
            abort_unless($user->hasVerifiedEmail(), 422);
            if ($user->getRawOriginal('two_factor_confirmed_at') === null) {
                throw ValidationException::withMessages(['user' => 'A platform account must have verified MFA before role assignment.']);
            }
            $alreadyAssigned = DB::table('user_platform_roles')->where('user_id', $user->getKey())->where('role_id', $role->getKey())->exists();
            if (! $alreadyAssigned) {
                DB::table('user_platform_roles')->insert([
                    'user_id' => $user->getKey(), 'role_id' => $role->getKey(), 'assigned_by' => $actor->getKey(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->audit->handle(null, $actor->getKey(), 'platform.role.assigned', User::class, $user->public_id, null, ['role' => $role->key], $correlationId);
            }

            return $user->refresh();
        }, 3);
    }

    public function revoke(User $actor, string $userPublicId, string $roleKey, ?string $correlationId): User
    {
        return DB::transaction(function () use ($actor, $userPublicId, $roleKey, $correlationId): User {
            abort_unless($actor->platformRoles()->where('key', 'platform.super_administrator')->exists(), 403);
            $role = AccessRole::query()->where('scope', 'platform')->where('key', $roleKey)->firstOrFail();
            $user = User::query()->where('public_id', $userPublicId)->lockForUpdate()->firstOrFail();
            $deleted = DB::table('user_platform_roles')->where('user_id', $user->getKey())->where('role_id', $role->getKey())->delete();
            if ($deleted) {
                $this->audit->handle(null, $actor->getKey(), 'platform.role.revoked', User::class, $user->public_id, ['role' => $role->key], null, $correlationId);
                $user->forceFill(['two_factor_version' => (int) $user->two_factor_version + 1])->save();
                $this->revokeSessions->handle($user);
            }

            return $user->refresh();
        }, 3);
    }
}
