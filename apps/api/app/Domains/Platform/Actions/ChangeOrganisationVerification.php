<?php

namespace App\Domains\Platform\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Websites\InvalidateWebsiteCache;
use App\Enums\VerificationStatus;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChangeOrganisationVerification
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly InvalidateWebsiteCache $websiteCache) {}

    public function handle(string $publicId, User $actor, VerificationStatus $to, ?string $reason, ?string $correlationId): Organisation
    {
        $organisation = DB::transaction(function () use ($publicId, $actor, $to, $reason, $correlationId): Organisation {
            $organisation = Organisation::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $from = VerificationStatus::tryFrom((string) $organisation->getRawOriginal('verification_status'));
            $allowed = match ($to) {
                VerificationStatus::UnderReview => [VerificationStatus::Submitted],
                VerificationStatus::MoreInformationRequired, VerificationStatus::Approved, VerificationStatus::Rejected => [VerificationStatus::UnderReview],
                default => [],
            };
            if (! $from || ! in_array($from, $allowed, true)) {
                throw ValidationException::withMessages(['verification_status' => 'This verification transition is not allowed.']);
            }
            $permission = $to === VerificationStatus::Approved ? 'platform.organisations.approve' : 'platform.organisations.review';
            $this->assertPlatformPermission($actor, $permission);
            if (in_array($to, [VerificationStatus::Rejected, VerificationStatus::MoreInformationRequired], true) && blank($reason)) {
                throw ValidationException::withMessages(['reason' => 'A reason is required for this transition.']);
            }
            $organisation->verification_status = $to;
            $organisation->save();
            $this->audit->handle($organisation->getKey(), $actor->getKey(), 'organisation.verification.'.$to->value, Organisation::class, $organisation->public_id, ['verification_status' => $from->value], ['verification_status' => $to->value], $correlationId, $reason);

            return $organisation->refresh();
        }, 3);
        $this->websiteCache->handle((int) $organisation->getKey());

        return $organisation;
    }

    private function assertPlatformPermission(User $actor, string $permission): void
    {
        abort_unless($actor->platformRoles()->whereHas('permissions', fn ($query) => $query->where('key', $permission))->exists(), 403);
    }
}
