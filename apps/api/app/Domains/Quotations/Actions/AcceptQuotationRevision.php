<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Enums\OrganisationStatus;
use App\Enums\VerificationStatus;
use App\Models\Quotation;
use App\Models\QuotationAcceptance;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AcceptQuotationRevision
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(Quotation $quotation, int $revisionNumber, ?User $customer, bool $guestAuthorized = false, ?string $correlationId = null): QuotationAcceptance
    {
        return DB::transaction(function () use ($quotation, $revisionNumber, $customer, $guestAuthorized, $correlationId): QuotationAcceptance {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            $request = QuoteRequest::query()->whereKey($locked->quote_request_id)->where('provider_organisation_id', $locked->provider_organisation_id)->lockForUpdate()->firstOrFail();
            if ($customer !== null) {
                if ((int) $request->customer_user_id !== (int) $customer->getKey() || ! $customer->hasVerifiedEmail()) {
                    throw ValidationException::withMessages(['customer' => 'A verified customer who owns this request must accept it.']);
                }
            } elseif (! $guestAuthorized || $request->contact_verified_at === null) {
                throw ValidationException::withMessages(['customer' => 'Verified guest contact access is required to accept this quotation.']);
            }
            $provider = $locked->provider()->firstOrFail();
            if ($provider->status !== OrganisationStatus::Active
                || $provider->verification_status !== VerificationStatus::Approved) {
                throw ValidationException::withMessages(['quotation' => 'The provider is not currently eligible for quotation acceptance.']);
            }
            $existing = QuotationAcceptance::query()->where('quotation_id', $locked->getKey())->first();
            if ($existing !== null) {
                if ($existing->revision->revision_number === $revisionNumber) {
                    return $existing;
                }
                throw ValidationException::withMessages(['quotation' => 'A quotation revision has already been accepted.']);
            }
            if ($locked->latest_revision !== $revisionNumber || $locked->status !== 'issued') {
                throw ValidationException::withMessages(['quotation' => 'Only the current issued revision can be accepted.']);
            }
            $revision = QuotationRevision::query()->where('quotation_id', $locked->getKey())->where('revision_number', $revisionNumber)->lockForUpdate()->firstOrFail();
            if ($revision->status !== 'issued' || $revision->valid_until === null || $revision->valid_until->lessThanOrEqualTo(now())) {
                if ($revision->valid_until !== null && $revision->valid_until->lessThanOrEqualTo(now())) {
                    $revision->forceFill(['status' => 'expired'])->save();
                    $locked->forceFill(['status' => 'expired'])->save();
                }
                throw ValidationException::withMessages(['quotation' => 'This quotation has expired or is no longer available.']);
            }
            if ($revision->type === 'estimated' || ! in_array($revision->type, ['fixed', 'manual'], true)) {
                throw ValidationException::withMessages(['quotation' => 'An estimate is not acceptance of a fixed-price transport agreement.']);
            }
            if (($revision->snapshot['inventory_confirmed'] ?? false) !== true) {
                throw ValidationException::withMessages(['inventory' => 'The provider must confirm the request inventory before a customer can accept.']);
            }
            $reasons = $revision->snapshot['manual_review_reasons'] ?? $revision->snapshot['pricing']['manual_review_reasons'] ?? [];
            if ($reasons !== []) {
                throw ValidationException::withMessages(['quotation' => 'Manual review must be completed before acceptance.']);
            }
            $acceptance = QuotationAcceptance::query()->create([
                'quotation_id' => $locked->getKey(), 'quotation_revision_id' => $revision->getKey(),
                'customer_user_id' => $customer?->getKey(), 'accepted_amount_minor' => $revision->total_minor,
                'currency' => $revision->currency, 'terms_version' => $revision->terms_version, 'accepted_at' => now(),
            ]);
            $locked->forceFill(['status' => 'accepted'])->save();
            $this->audit->handle($locked->provider_organisation_id, $customer?->getKey(), 'quotation.accepted', 'quotation', $locked->public_id, ['status' => 'issued'], ['status' => 'accepted', 'revision' => $revision->revision_number, 'total_minor' => $revision->total_minor, 'currency' => $revision->currency], $correlationId);
            DB::table('outbox_events')->insert([
                'id' => (string) Str::ulid(), 'event_type' => 'QuotationAccepted.v1', 'aggregate_type' => 'quotation',
                'aggregate_id' => $locked->public_id, 'organisation_id' => $locked->provider_organisation_id,
                'payload_version' => 1, 'payload' => json_encode(['quotation_id' => $locked->public_id, 'revision' => $revision->revision_number, 'amount_minor' => $revision->total_minor, 'currency' => $revision->currency, 'acceptance_id' => $acceptance->getKey()], JSON_THROW_ON_ERROR),
                'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $acceptance;
        });
    }
}
