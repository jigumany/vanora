<?php

namespace App\Domains\Platform\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Enums\OrganisationStatus;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChangeOrganisationOperationalStatus
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(string $publicId, User $actor, OrganisationStatus $to, string $reason, ?string $correlationId): Organisation
    {
        return DB::transaction(function () use ($publicId, $actor, $to, $reason, $correlationId): Organisation {
            $organisation = Organisation::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $from = OrganisationStatus::tryFrom((string) $organisation->getRawOriginal('status'));
            $allowed = $to === OrganisationStatus::Suspended
                ? [OrganisationStatus::Active, OrganisationStatus::Inactive]
                : ($to === OrganisationStatus::Active ? [OrganisationStatus::Suspended] : []);
            if (! $from || ! in_array($from, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'This operational transition is not allowed.']);
            }
            abort_unless($actor->platformRoles()->whereHas('permissions', fn ($query) => $query->where('key', 'platform.organisations.suspend'))->exists(), 403);
            if (blank($reason)) {
                throw ValidationException::withMessages(['reason' => 'A reason is required.']);
            }
            $organisation->status = $to;
            $organisation->save();
            $this->audit->handle($organisation->getKey(), $actor->getKey(), 'organisation.operational.'.$to->value, Organisation::class, $organisation->public_id, ['status' => $from->value], ['status' => $to->value], $correlationId, $reason);

            return $organisation->refresh();
        }, 3);
    }
}
