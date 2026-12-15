<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ResolveQuotationReview
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** @return array<string,mixed> */
    public function handle(Quotation $quotation, User $actor, string $reason, ?string $correlationId): array
    {
        return DB::transaction(function () use ($quotation, $actor, $reason, $correlationId): array {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['quotation' => 'Review can only be resolved on a draft quotation.']);
            }
            $revision = QuotationRevision::query()->where('quotation_id', $locked->getKey())->where('revision_number', $locked->latest_revision)->lockForUpdate()->firstOrFail();
            $snapshot = $revision->snapshot;
            $calculation = $snapshot['calculation'] ?? null;
            if ($revision->status !== 'draft' || ! is_array($calculation) || ! is_array($calculation['pricing'] ?? null)) {
                throw ValidationException::withMessages(['quotation' => 'Calculate the draft before resolving review flags.']);
            }
            $reasons = array_values(array_unique($calculation['manual_review_reasons'] ?? []));
            if ($reasons === []) {
                throw ValidationException::withMessages(['quotation' => 'There are no outstanding review flags to resolve.']);
            }
            $request = QuoteRequest::query()->whereKey($locked->quote_request_id)
                ->where('provider_organisation_id', $locked->provider_organisation_id)->firstOrFail();
            if (($calculation['snapshot']['request_fingerprint'] ?? null) !== app(QuoteRequestFingerprint::class)->make($request)) {
                throw ValidationException::withMessages(['quotation' => 'The request changed after calculation. Recalculate before resolving review flags.']);
            }
            if (mb_strlen(trim($reason)) < 10 || mb_strlen(trim($reason)) > 500) {
                throw ValidationException::withMessages(['reason' => 'Provide an audit reason between 10 and 500 characters.']);
            }
            $snapshot['review_resolution'] = ['resolved_flags' => $reasons, 'reason' => trim($reason), 'actor_id' => $actor->getKey(), 'resolved_at' => now()->toISOString()];
            $snapshot['manual_review_reasons'] = [];
            $calculation['manual_review_reasons'] = [];
            $calculation['snapshot']['manual_review_reasons'] = [];
            $calculation['snapshot']['acceptance_allowed'] = true;
            $calculation['snapshot']['review_resolution'] = $snapshot['review_resolution'];
            $calculation['snapshot']['manual_review_reasons'] = [];
            $calculation['pricing']['manual_review_reasons'] = [];
            $snapshot['calculation'] = $calculation;
            $revision->forceFill(['snapshot' => $snapshot])->save();
            $this->audit->handle($locked->provider_organisation_id, $actor->getKey(), 'quotation.review.resolved', 'quotation', $locked->public_id,
                ['manual_review_reasons' => $reasons], ['manual_review_reasons' => [], 'reviewed_by' => $actor->getKey()], $correlationId, trim($reason));

            return $calculation;
        });
    }
}
