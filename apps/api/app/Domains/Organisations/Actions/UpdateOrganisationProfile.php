<?php

namespace App\Domains\Organisations\Actions;

use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UpdateOrganisationProfile
{
    /** @param array<string, mixed> $attributes */
    public function handle(Organisation $organisation, User $actor, array $attributes, ?string $correlationId): Organisation
    {
        return DB::transaction(function () use ($organisation, $actor, $attributes, $correlationId): Organisation {
            $organisation = Organisation::query()->whereKey($organisation->getKey())->lockForUpdate()->firstOrFail();
            $before = Arr::only($organisation->getAttributes(), array_keys($attributes));
            $organisation->fill($attributes)->save();

            DB::table('audit_events')->insert([
                'id' => (string) Str::ulid(),
                'organisation_id' => $organisation->getKey(),
                'actor_id' => $actor->getKey(),
                'action' => 'organisation.updated',
                'subject_type' => Organisation::class,
                'subject_id' => $organisation->public_id,
                'before' => json_encode($before, JSON_THROW_ON_ERROR),
                'after' => json_encode(Arr::only($organisation->getAttributes(), array_keys($attributes)), JSON_THROW_ON_ERROR),
                'correlation_id' => $correlationId,
                'metadata' => '{}',
                'recorded_at' => now(),
            ]);

            return $organisation->refresh();
        });
    }
}
