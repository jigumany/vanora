<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Enums\OrganisationStatus;
use App\Enums\VerificationStatus;
use App\Models\Quotation;
use App\Models\QuotationLineItem;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class IssueQuotationRevision
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly QuoteRequestFingerprint $fingerprint) {}

    /** @param array<string, mixed> $snapshot @param array<string, mixed> $pricing */
    public function handle(Quotation $quotation, User $actor, string $type, array $snapshot, array $pricing, \DateTimeInterface $validUntil, ?string $correlationId = null): QuotationRevision
    {
        return DB::transaction(function () use ($quotation, $actor, $type, $snapshot, $pricing, $validUntil, $correlationId): QuotationRevision {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            $provider = $locked->provider()->firstOrFail();
            if ($provider->status !== OrganisationStatus::Active || $provider->verification_status !== VerificationStatus::Approved) {
                throw ValidationException::withMessages(['quotation' => 'Only an active, approved provider can issue a quotation.']);
            }
            $request = QuoteRequest::query()->whereKey($locked->quote_request_id)
                ->where('provider_organisation_id', $locked->provider_organisation_id)->with('items')->lockForUpdate()->firstOrFail();
            $revision = QuotationRevision::query()->where('quotation_id', $locked->getKey())->where('revision_number', $locked->latest_revision)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['quotation' => 'Only a quotation draft can be issued.']);
            }
            if ($revision->status !== 'draft' || ! in_array($type, ['estimated', 'fixed', 'manual'], true)) {
                throw ValidationException::withMessages(['quotation' => 'Only the current draft revision can be issued.']);
            }
            if ($validUntil <= now()) {
                throw ValidationException::withMessages(['valid_until' => 'Quotation validity must be in the future.']);
            }
            $expectedFingerprint = $snapshot['calculation']['snapshot']['request_fingerprint']
                ?? $snapshot['request_fingerprint']
                ?? null;
            $currentFingerprint = $this->fingerprint->make($request);
            if (! is_string($expectedFingerprint) || ! hash_equals($expectedFingerprint, $currentFingerprint)) {
                throw ValidationException::withMessages(['inventory' => 'The request changed after calculation. Recalculate it before issuing.']);
            }
            if ($type === 'fixed' && ($snapshot['inventory_confirmed'] ?? false) !== true) {
                throw ValidationException::withMessages(['inventory' => 'A fixed quotation requires confirmed inventory.']);
            }
            $draftSnapshot = $revision->snapshot;
            if (($draftSnapshot['calculation']['snapshot']['request_fingerprint'] ?? null) !== $currentFingerprint) {
                throw ValidationException::withMessages(['pricing' => 'Recalculate the draft before issuing its price.']);
            }
            $calculationSnapshot = $draftSnapshot['calculation']['snapshot'] ?? [];
            $draftReasons = $calculationSnapshot['manual_review_reasons']
                ?? $draftSnapshot['calculation']['manual_review_reasons']
                ?? $draftSnapshot['manual_review_reasons']
                ?? $pricing['manual_review_reasons'] ?? [];
            $reviewResolved = is_array($calculationSnapshot) && (isset($calculationSnapshot['review_resolution'])
                || isset($calculationSnapshot['manual_price_review']));
            $manualReasons = $reviewResolved ? [] : $draftReasons;
            if ($type === 'fixed' && $manualReasons !== []) {
                throw ValidationException::withMessages(['quotation' => 'This request requires manual assessment and cannot be issued as a fixed quotation.']);
            }
            if (! $this->samePayload($draftSnapshot['calculation']['pricing'] ?? null, $pricing)) {
                throw ValidationException::withMessages(['pricing' => 'Issue the stored draft price. Use an audited adjustment or manual price action to change it.']);
            }
            if ($type === 'manual' && ! $reviewResolved) {
                throw ValidationException::withMessages(['pricing' => 'A manual quotation requires a recorded manual price or resolved provider review.']);
            }
            $lines = $pricing['lines'] ?? null;
            if (! is_array($lines) || ! isset($pricing['total_minor'], $pricing['subtotal_minor'], $pricing['discount_minor'], $pricing['tax_minor'])) {
                throw ValidationException::withMessages(['pricing' => 'A complete deterministic pricing result is required.']);
            }
            foreach (['total_minor', 'subtotal_minor', 'discount_minor', 'tax_minor'] as $key) {
                if (! is_int($pricing[$key]) || $pricing[$key] < 0) {
                    throw ValidationException::withMessages(['pricing' => 'Pricing amounts must be non-negative integer minor units.']);
                }
            }
            if (! is_string($pricing['currency'] ?? null) || preg_match('/^[A-Z]{3}$/', $pricing['currency']) !== 1) {
                throw ValidationException::withMessages(['pricing' => 'Pricing currency must be a valid ISO code.']);
            }
            if (strtoupper((string) $provider->currency) !== $pricing['currency']) {
                throw ValidationException::withMessages(['pricing' => 'Quotation currency must match the provider currency.']);
            }
            $minimumAdjustment = $pricing['minimum_adjustment_minor'] ?? 0;
            if (! is_int($minimumAdjustment) || $minimumAdjustment < 0 || $pricing['discount_minor'] > $pricing['subtotal_minor']
                || $pricing['tax_minor'] > $pricing['total_minor']) {
                throw ValidationException::withMessages(['pricing' => 'Quotation totals must be non-negative and internally consistent.']);
            }
            $netBeforeTax = $pricing['subtotal_minor'] - $pricing['discount_minor'];
            if ($minimumAdjustment > PHP_INT_MAX - $netBeforeTax) {
                throw ValidationException::withMessages(['pricing' => 'The quotation total does not reconcile with its net price, minimum and tax.']);
            }
            $netPayable = $netBeforeTax + $minimumAdjustment;
            $inclusiveTaxIndex = array_search('tax', array_column($pricing['lines'], 'code'), true);
            $inclusiveTaxLine = is_int($inclusiveTaxIndex) ? $pricing['lines'][$inclusiveTaxIndex] : [];
            $inclusiveTax = ($pricing['tax_mode'] ?? null) === 'inclusive'
                || (($inclusiveTaxLine['metadata']['mode'] ?? null) === 'inclusive');
            $totalsReconcile = ($inclusiveTax && $pricing['total_minor'] === $netPayable)
                || ($pricing['tax_minor'] <= PHP_INT_MAX - $netPayable
                    && $pricing['total_minor'] === $netPayable + $pricing['tax_minor']);
            if (! $totalsReconcile) {
                throw ValidationException::withMessages(['pricing' => 'The quotation total does not reconcile with its net price, minimum and tax.']);
            }
            $lineTotal = 0;
            $lineSubtotal = $lineMinimum = $lineDiscount = $lineTax = 0;
            $lineCodes = [];
            foreach ($lines as $line) {
                foreach (['code', 'description', 'quantity', 'unit', 'unit_rate_minor', 'net_minor', 'discount_minor', 'tax_minor', 'total_minor'] as $key) {
                    if (! array_key_exists($key, $line)) {
                        throw ValidationException::withMessages(['pricing' => 'A pricing line is incomplete.']);
                    }
                }
                if (! is_string($line['code']) || $line['code'] === '' || isset($lineCodes[$line['code']])
                    || ! is_string($line['description']) || trim($line['description']) === ''
                    || ! is_string($line['quantity']) || $line['quantity'] === '' || ! is_string($line['unit']) || $line['unit'] === '') {
                    throw ValidationException::withMessages(['pricing' => 'Pricing line identifiers and descriptions must be unique and complete.']);
                }
                $lineCodes[$line['code']] = true;
                foreach (['unit_rate_minor', 'net_minor', 'discount_minor', 'tax_minor', 'total_minor'] as $key) {
                    if (! is_int($line[$key])) {
                        throw ValidationException::withMessages(['pricing' => 'Pricing line amounts must be integer minor units.']);
                    }
                }
                if (($line['code'] === 'discount' && ($line['net_minor'] > 0 || $line['tax_minor'] !== 0
                        || -$line['net_minor'] !== $line['discount_minor'] || $line['total_minor'] !== $line['net_minor']))
                    || ($line['code'] !== 'discount' && ($line['net_minor'] < 0 || $line['discount_minor'] !== 0))) {
                    throw ValidationException::withMessages(['pricing' => 'Pricing line discount and net amounts are inconsistent.']);
                }
                $includedTaxLine = $line['code'] === 'tax' && (($line['metadata']['mode'] ?? null) === 'inclusive'
                    || ($pricing['tax_mode'] ?? null) === 'inclusive');
                if ($line['discount_minor'] < 0 || $line['tax_minor'] < 0
                    || ($includedTaxLine
                        ? ($line['net_minor'] !== 0 || $line['total_minor'] !== 0)
                        : ($line['tax_minor'] > PHP_INT_MAX - max(0, $line['net_minor'])
                            || $line['total_minor'] !== $line['net_minor'] + $line['tax_minor']))) {
                    throw ValidationException::withMessages(['pricing' => 'Pricing line amounts do not reconcile.']);
                }
                if (($line['total_minor'] > 0 && $lineTotal > PHP_INT_MAX - $line['total_minor']) || ($line['total_minor'] < 0 && $lineTotal < PHP_INT_MIN - $line['total_minor'])) {
                    throw ValidationException::withMessages(['pricing' => 'Pricing lines exceed supported integer totals.']);
                }
                $lineTotal += $line['total_minor'];
                if ($line['discount_minor'] > PHP_INT_MAX - $lineDiscount || $line['tax_minor'] > PHP_INT_MAX - $lineTax) {
                    throw ValidationException::withMessages(['pricing' => 'Pricing line totals exceed supported integer limits.']);
                }
                $lineDiscount += $line['discount_minor'];
                $lineTax += $line['tax_minor'];
                if ($line['code'] === 'minimum_charge') {
                    if ($line['net_minor'] > PHP_INT_MAX - $lineMinimum) {
                        throw ValidationException::withMessages(['pricing' => 'Pricing line totals exceed supported integer limits.']);
                    }
                    $lineMinimum += $line['net_minor'];
                } elseif (! in_array($line['code'], ['tax', 'discount'], true)) {
                    if ($line['net_minor'] > PHP_INT_MAX - $lineSubtotal) {
                        throw ValidationException::withMessages(['pricing' => 'Pricing line totals exceed supported integer limits.']);
                    }
                    $lineSubtotal += $line['net_minor'];
                }
            }
            if ($lineTotal !== $pricing['total_minor'] || $lineSubtotal !== $pricing['subtotal_minor']
                || $lineMinimum !== $minimumAdjustment || $lineDiscount !== $pricing['discount_minor'] || $lineTax !== $pricing['tax_minor']) {
                throw ValidationException::withMessages(['pricing' => 'Itemised lines do not reconcile to the quotation total.']);
            }

            $snapshot['pricing'] = $pricing;
            $snapshot['quotation_type'] = $type;
            $snapshot['manual_review_reasons'] = $manualReasons;
            $revision->forceFill([
                'type' => $type, 'currency' => $pricing['currency'],
                'subtotal_minor' => $pricing['subtotal_minor'], 'discount_minor' => $pricing['discount_minor'],
                'tax_minor' => $pricing['tax_minor'], 'total_minor' => $pricing['total_minor'],
                'rate_card_version_id' => $pricing['rate_card_version_id'] ?? null,
                'snapshot' => $snapshot, 'valid_until' => $validUntil,
            ])->save();
            foreach (array_values($lines) as $position => $line) {
                QuotationLineItem::query()->create([
                    'quotation_revision_id' => $revision->getKey(), 'position' => $position,
                    'code' => $line['code'], 'description' => $line['description'], 'quantity' => (string) $line['quantity'],
                    'unit' => $line['unit'], 'unit_rate_minor' => $line['unit_rate_minor'], 'net_minor' => $line['net_minor'],
                    'discount_minor' => $line['discount_minor'], 'tax_minor' => $line['tax_minor'], 'total_minor' => $line['total_minor'],
                    'metadata' => $line['metadata'] ?? [],
                ]);
            }
            $revision->forceFill(['status' => 'issued', 'issued_at' => now()])->save();
            $locked->forceFill(['status' => 'issued'])->save();
            $this->audit->handle($locked->provider_organisation_id, $actor->getKey(), 'quotation.issued', 'quotation', $locked->public_id, ['status' => $quotation->status], ['status' => 'issued', 'revision' => $revision->revision_number, 'total_minor' => $revision->total_minor, 'currency' => $revision->currency], $correlationId);
            DB::table('outbox_events')->insert([
                'id' => (string) Str::ulid(), 'event_type' => 'QuotationIssued.v1', 'aggregate_type' => 'quotation',
                'aggregate_id' => $locked->public_id, 'organisation_id' => $locked->provider_organisation_id,
                'payload_version' => 1, 'payload' => json_encode(['quotation_id' => $locked->public_id, 'revision' => $revision->revision_number, 'amount_minor' => $revision->total_minor, 'currency' => $revision->currency], JSON_THROW_ON_ERROR),
                'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $revision->load('lineItems');
        });
    }

    private function samePayload(mixed $stored, mixed $submitted): bool
    {
        if (! is_array($stored) || ! is_array($submitted)) {
            return $stored === $submitted;
        }
        $canonicalize = function (array $value) use (&$canonicalize): array {
            foreach ($value as $key => $nested) {
                if (is_array($nested)) {
                    $value[$key] = $canonicalize($nested);
                }
            }
            if (! array_is_list($value)) {
                ksort($value);
            }

            return $value;
        };

        return $canonicalize($stored) === $canonicalize($submitted);
    }
}
