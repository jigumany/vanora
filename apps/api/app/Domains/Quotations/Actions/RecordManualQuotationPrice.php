<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Models\Organisation;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecordManualQuotationPrice
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly QuoteRequestFingerprint $fingerprint) {}

    /** @return array<string, mixed> */
    public function handle(Quotation $quotation, User $actor, int $amountMinor, int $taxMinor, string $taxMode,
        string $description, string $reason, ?string $correlationId): array
    {
        if ($amountMinor <= 0 || $amountMinor > 1_000_000_000 || $taxMinor < 0 || $taxMinor > 1_000_000_000 || ! in_array($taxMode, ['none', 'exclusive'], true)
            || trim($description) === '' || mb_strlen(trim($description)) > 240
            || mb_strlen(trim($reason)) < 10 || mb_strlen(trim($reason)) > 500) {
            throw ValidationException::withMessages(['pricing' => 'The manual price, tax treatment, description and review reason are invalid.']);
        }
        if ($taxMode === 'none' && $taxMinor !== 0) {
            throw ValidationException::withMessages(['tax_minor' => 'Tax must be zero when tax treatment is none.']);
        }

        return DB::transaction(function () use ($quotation, $actor, $amountMinor, $taxMinor, $taxMode, $description, $reason, $correlationId): array {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['quotation' => 'A manual price can only be recorded on a draft quotation.']);
            }
            $revision = QuotationRevision::query()->where('quotation_id', $locked->getKey())
                ->where('revision_number', $locked->latest_revision)->lockForUpdate()->firstOrFail();
            if ($revision->status !== 'draft') {
                throw ValidationException::withMessages(['quotation' => 'Only the current draft revision can receive a manual price.']);
            }
            $request = QuoteRequest::query()->whereKey($locked->quote_request_id)
                ->where('provider_organisation_id', $locked->provider_organisation_id)->with('items')->lockForUpdate()->firstOrFail();
            if (! $request->inventory_confirmed || ! $request->items()->exists()) {
                throw ValidationException::withMessages(['inventory' => 'Confirm a non-empty inventory before recording a manual quotation price.']);
            }
            $existingSnapshot = $revision->snapshot;
            if (! is_array($existingSnapshot['calculation'] ?? null)
                || ! is_array($existingSnapshot['calculation']['snapshot'] ?? null)) {
                throw ValidationException::withMessages(['quotation' => 'Calculate the draft first to capture route, capacity, labour and inventory review inputs.']);
            }
            $expectedFingerprint = $existingSnapshot['calculation']['snapshot']['request_fingerprint'] ?? null;
            if (! is_string($expectedFingerprint) || ! hash_equals($expectedFingerprint, $this->fingerprint->make($request))) {
                throw ValidationException::withMessages(['inventory' => 'The request changed after calculation. Recalculate before recording a manual price.']);
            }
            $provider = Organisation::query()->findOrFail($locked->provider_organisation_id);
            $total = $amountMinor + $taxMinor;
            $lines = [[
                'code' => 'manual_provider_price', 'description' => trim($description), 'quantity' => '1', 'unit' => 'fixed',
                'unit_rate_minor' => $amountMinor, 'net_minor' => $amountMinor, 'discount_minor' => 0,
                'tax_minor' => $taxMinor, 'total_minor' => $total,
                'metadata' => ['tax_mode' => $taxMode],
            ]];
            $pricing = [
                'currency' => strtoupper($provider->currency), 'lines' => $lines,
                'subtotal_minor' => $amountMinor, 'discount_minor' => 0, 'minimum_adjustment_minor' => 0,
                'tax_minor' => $taxMinor, 'total_minor' => $total, 'calculator_version' => 'manual-provider-entry',
                'rate_card_version_id' => null, 'assumptions' => ['Provider-entered manual price; availability is not reserved.'],
                'manual_review_reasons' => [], 'tax_mode' => $taxMode,
            ];
            $snapshot = $existingSnapshot;
            $calculation = $snapshot['calculation'];
            $calculation['pricing'] = $pricing;
            $calculation['rate_card'] = null;
            $calculation['pricing_inputs'] = ['manual_provider_price' => true];
            $calculation['manual_review_reasons'] = [];
            $calculation['manual_price_review'] = ['description' => trim($description), 'reason' => trim($reason),
                'actor_id' => $actor->getKey(), 'tax_mode' => $taxMode, 'recorded_at' => now()->toISOString()];
            $calculation['snapshot'] = [...$calculation['snapshot'],
                'manual_review_reasons' => [], 'acceptance_allowed' => true, 'inventory_confirmed' => $request->inventory_confirmed,
                'manual_price_review' => ['description' => trim($description), 'tax_mode' => $taxMode]];
            $snapshot['calculation'] = $calculation;
            $snapshot['manual_review_reasons'] = [];
            $snapshot['manual_price_review'] = ['description' => trim($description), 'reason' => trim($reason),
                'actor_id' => $actor->getKey(), 'tax_mode' => $taxMode, 'recorded_at' => now()->toISOString()];
            $revision->forceFill(['snapshot' => $snapshot])->save();
            $this->audit->handle($locked->provider_organisation_id, $actor->getKey(), 'quotation.manual_price.recorded',
                'quotation', $locked->public_id, null, ['amount_minor' => $amountMinor, 'tax_minor' => $taxMinor,
                    'total_minor' => $total, 'currency' => $pricing['currency'], 'description' => trim($description)],
                $correlationId, trim($reason));

            return $calculation;
        });
    }
}
