<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RejectQuotation
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(Quotation $quotation, ?User $customer, bool $guestAuthorized, int $revisionNumber, ?string $correlationId = null): Quotation
    {
        return DB::transaction(function () use ($quotation, $customer, $guestAuthorized, $revisionNumber, $correlationId): Quotation {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            $request = QuoteRequest::query()->whereKey($locked->quote_request_id)->where('provider_organisation_id', $locked->provider_organisation_id)->lockForUpdate()->firstOrFail();
            if ($customer !== null) {
                if ((int) $request->customer_user_id !== (int) $customer->getKey()) {
                    throw ValidationException::withMessages(['customer' => 'This quotation does not belong to the signed-in customer.']);
                }
            } elseif (! $guestAuthorized || $request->contact_verified_at === null) {
                throw ValidationException::withMessages(['customer' => 'Verified guest contact access is required.']);
            }
            if ($locked->latest_revision !== $revisionNumber || $locked->status !== 'issued') {
                throw ValidationException::withMessages(['quotation' => 'Only the current issued revision can be rejected.']);
            }
            $revision = QuotationRevision::query()->where('quotation_id', $locked->getKey())->where('revision_number', $revisionNumber)->lockForUpdate()->firstOrFail();
            if ($revision->status !== 'issued' || $revision->valid_until === null || $revision->valid_until->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages(['quotation' => 'This revision is not available.']);
            }
            $revision->forceFill(['status' => 'rejected'])->save();
            $locked->forceFill(['status' => 'rejected'])->save();
            $this->audit->handle($locked->provider_organisation_id, $customer?->getKey(), 'quotation.rejected', 'quotation', $locked->public_id, ['status' => 'issued'], ['status' => 'rejected', 'revision' => $revisionNumber], $correlationId);

            return $locked->refresh();
        });
    }
}
