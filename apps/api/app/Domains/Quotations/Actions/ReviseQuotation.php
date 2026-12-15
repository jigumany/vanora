<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReviseQuotation
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(Quotation $quotation, User $actor, string $reason, ?string $correlationId = null): QuotationRevision
    {
        return DB::transaction(function () use ($quotation, $actor, $reason, $correlationId): QuotationRevision {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->acceptances()->exists()) {
                throw ValidationException::withMessages(['quotation' => 'An accepted quotation cannot be revised.']);
            }
            if (! in_array($locked->status, ['issued', 'expired'], true)) {
                throw ValidationException::withMessages(['quotation' => 'Only issued or expired quotations can be revised.']);
            }
            $previous = QuotationRevision::query()->where('quotation_id', $locked->getKey())->where('revision_number', $locked->latest_revision)->lockForUpdate()->firstOrFail();
            $previous->forceFill(['status' => 'superseded'])->save();
            $revisionNumber = $locked->latest_revision + 1;
            $snapshot = $previous->snapshot;
            unset($snapshot['calculation'], $snapshot['pricing'], $snapshot['manual_review_reasons'], $snapshot['review_resolution']);
            $snapshot['schema_version'] = 1;
            $snapshot['revision_reason'] = trim($reason);
            $snapshot['based_on_revision'] = $previous->revision_number;
            $revision = QuotationRevision::query()->create([
                'quotation_id' => $locked->getKey(), 'revision_number' => $revisionNumber,
                'type' => $previous->type, 'status' => 'draft', 'currency' => $previous->currency,
                'snapshot' => $snapshot, 'terms_version' => $previous->terms_version,
                'customer_terms' => $previous->customer_terms, 'created_by' => $actor->getKey(),
            ]);
            $locked->forceFill(['latest_revision' => $revisionNumber, 'status' => 'draft'])->save();
            $this->audit->handle($locked->provider_organisation_id, $actor->getKey(), 'quotation.revised', 'quotation', $locked->public_id, ['revision' => $previous->revision_number], ['revision' => $revisionNumber], $correlationId, $reason);

            return $revision;
        });
    }
}
