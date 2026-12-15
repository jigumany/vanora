<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class WithdrawQuotation
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(Quotation $quotation, User $actor, string $reason, ?string $correlationId = null): Quotation
    {
        return DB::transaction(function () use ($quotation, $actor, $reason, $correlationId): Quotation {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'issued') {
                throw ValidationException::withMessages(['quotation' => 'Only an issued quotation can be withdrawn.']);
            }
            $revision = QuotationRevision::query()->where('quotation_id', $locked->getKey())->where('revision_number', $locked->latest_revision)->lockForUpdate()->firstOrFail();
            if ($revision->valid_until !== null && $revision->valid_until->isPast()) {
                throw ValidationException::withMessages(['quotation' => 'An expired quotation cannot be withdrawn.']);
            }
            $revision->forceFill(['status' => 'withdrawn'])->save();
            $locked->forceFill(['status' => 'withdrawn'])->save();
            $this->audit->handle($locked->provider_organisation_id, $actor->getKey(), 'quotation.withdrawn', 'quotation', $locked->public_id, ['status' => 'issued'], ['status' => 'withdrawn'], $correlationId, $reason);
            DB::table('outbox_events')->insert([
                'id' => (string) Str::ulid(), 'event_type' => 'QuotationWithdrawn.v1', 'aggregate_type' => 'quotation',
                'aggregate_id' => $locked->public_id, 'organisation_id' => $locked->provider_organisation_id,
                'payload_version' => 1, 'payload' => json_encode(['quotation_id' => $locked->public_id, 'revision' => $revision->revision_number], JSON_THROW_ON_ERROR),
                'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $locked->refresh();
        });
    }
}
