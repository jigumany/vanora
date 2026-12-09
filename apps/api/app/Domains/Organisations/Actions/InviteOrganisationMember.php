<?php

namespace App\Domains\Organisations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Enums\MembershipStatus;
use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\OrganisationInvitation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InviteOrganisationMember
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** @param array{email: string, role: string} $data */
    public function create(Organisation $organisation, User $actor, array $data, ?string $correlationId): OrganisationInvitation
    {
        return $this->issue($organisation, $actor, mb_strtolower(trim($data['email'])), $data['role'], $correlationId, null);
    }

    public function resend(Organisation $organisation, User $actor, OrganisationInvitation $invitation, ?string $correlationId): OrganisationInvitation
    {
        if ($invitation->accepted_at || $invitation->revoked_at) {
            throw ValidationException::withMessages(['invitation' => 'This invitation can no longer be resent.']);
        }

        return $this->issue($organisation, $actor, $invitation->email, $invitation->role()->value('key'), $correlationId, $invitation);
    }

    private function issue(Organisation $organisation, User $actor, string $email, string $roleKey, ?string $correlationId, ?OrganisationInvitation $existing): OrganisationInvitation
    {
        return DB::transaction(function () use ($organisation, $actor, $email, $roleKey, $correlationId, $existing): OrganisationInvitation {
            $organisation = Organisation::query()->whereKey($organisation->getKey())->lockForUpdate()->firstOrFail();
            $actorMembership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->where('user_id', $actor->getKey())->where('status', MembershipStatus::Active->value)->firstOrFail();
            $role = AccessRole::query()->where('scope', 'organisation')->where('key', $roleKey)->firstOrFail();
            abort_if($role->key === 'organisation.owner', 403);
            abort_unless($actorMembership->role()->whereHas('permissions', fn ($query) => $query->where('key', 'organisation.members.invite'))->exists(), 403);
            $actorPermissionIds = $actorMembership->role()->firstOrFail()->permissions()->pluck('permissions.id')->all();
            abort_if($role->permissions()->whereNotIn('permissions.id', $actorPermissionIds)->exists(), 403);

            $existingMember = User::query()->where('email', $email)->first();
            if ($existingMember && OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->where('user_id', $existingMember->getKey())->where('status', MembershipStatus::Active->value)->exists()) {
                throw ValidationException::withMessages(['email' => 'This user is already an active member.']);
            }

            $before = $existing ? ['token_rotated' => true, 'expires_at' => $existing->expires_at->toISOString()] : null;
            if ($existing) {
                $invitation = OrganisationInvitation::query()->whereKey($existing->getKey())->where('organisation_id', $organisation->getKey())->lockForUpdate()->firstOrFail();
                if ($invitation->accepted_at || $invitation->revoked_at) {
                    throw ValidationException::withMessages(['invitation' => 'This invitation can no longer be resent.']);
                }
            } else {
                $invitation = OrganisationInvitation::query()->where('organisation_id', $organisation->getKey())
                    ->whereRaw('LOWER(email) = ?', [$email])->whereNull('accepted_at')->whereNull('revoked_at')
                    ->lockForUpdate()->first();
                if (! $invitation) {
                    $invitation = new OrganisationInvitation;
                    $invitation->organisation_id = $organisation->getKey();
                    $invitation->email = $email;
                    $invitation->role_id = $role->getKey();
                    $invitation->invited_by = $actor->getKey();
                } else {
                    $before = ['token_rotated' => true, 'expires_at' => $invitation->expires_at->toISOString()];
                }
            }

            $token = Str::random(64);
            $invitation->role_id = $role->getKey();
            $invitation->invited_by = $actor->getKey();
            $invitation->token_hash = hash('sha256', $token);
            $invitation->expires_at = now()->addHours(config('vanora.invitation_expires_hours', 72));
            $invitation->revoked_at = null;
            $invitation->save();
            DB::table('outbox_events')->insert([
                'id' => (string) Str::ulid(), 'event_type' => 'organisation.invitation.created.v1',
                'aggregate_type' => 'organisation_invitation', 'aggregate_id' => $invitation->public_id,
                'organisation_id' => $organisation->getKey(), 'payload_version' => 1,
                'payload' => json_encode(['invitation_id' => $invitation->public_id, 'encrypted_token' => Crypt::encryptString($token)], JSON_THROW_ON_ERROR),
                'status' => 'pending', 'available_at' => now(), 'attempts' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->handle($organisation->getKey(), $actor->getKey(), $before ? 'invitation.resent' : 'invitation.created', OrganisationInvitation::class, $invitation->public_id, $before, ['email' => $email, 'role' => $role->key, 'expires_at' => $invitation->expires_at->toISOString()], $correlationId);

            return $invitation->refresh();
        }, 3);
    }
}
