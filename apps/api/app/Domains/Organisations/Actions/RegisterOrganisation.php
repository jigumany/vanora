<?php

namespace App\Domains\Organisations\Actions;

use App\Enums\MembershipStatus;
use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RegisterOrganisation
{
    /** @param array{name: string, legal_name?: ?string, slug: string, type: string, contact_email?: ?string, contact_phone?: ?string} $data */
    public function handle(User $owner, array $data, ?string $correlationId): Organisation
    {
        return DB::transaction(function () use ($owner, $data, $correlationId): Organisation {
            $role = AccessRole::query()->where('key', 'organisation.owner')->where('scope', 'organisation')->firstOrFail();
            $organisation = new Organisation($data);
            $organisation->forceFill([
                'public_id' => (string) Str::ulid(),
                'country_code' => 'GB',
                'timezone' => 'Europe/London',
                'currency' => 'GBP',
                'status' => 'active',
                'verification_status' => 'draft',
                'created_by' => $owner->getKey(),
            ])->save();
            OrganisationMembership::query()->create([
                'public_id' => (string) Str::ulid(),
                'organisation_id' => $organisation->getKey(),
                'user_id' => $owner->getKey(),
                'role_id' => $role->getKey(),
                'status' => MembershipStatus::Active,
                'joined_at' => now(),
            ]);
            DB::table('audit_events')->insert([
                'id' => (string) Str::ulid(),
                'organisation_id' => $organisation->getKey(),
                'actor_id' => $owner->getKey(),
                'action' => 'organisation.created',
                'subject_type' => Organisation::class,
                'subject_id' => $organisation->public_id,
                'after' => json_encode(['name' => $organisation->name, 'status' => 'active', 'verification_status' => 'draft'], JSON_THROW_ON_ERROR),
                'correlation_id' => $correlationId,
                'metadata' => '{}',
                'recorded_at' => now(),
            ]);
            DB::table('outbox_events')->insert([
                'id' => (string) Str::ulid(),
                'event_type' => 'organisation.created.v1',
                'aggregate_type' => 'organisation',
                'aggregate_id' => $organisation->public_id,
                'organisation_id' => $organisation->getKey(),
                'payload_version' => 1,
                'payload' => json_encode(['organisation_id' => $organisation->public_id], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'available_at' => now(),
                'attempts' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $organisation;
        });
    }
}
