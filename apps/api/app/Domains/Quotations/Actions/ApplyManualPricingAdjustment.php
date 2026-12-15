<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Pricing\CalculatePrice;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApplyManualPricingAdjustment
{
    public function __construct(private readonly CalculatePrice $calculator, private readonly RecordAuditEvent $audit) {}

    /** @return array<string, mixed> */
    public function handle(Quotation $quotation, User $actor, int $amountMinor, string $description, string $reason, ?string $correlationId): array
    {
        if ($amountMinor === 0 || trim($description) === '' || mb_strlen(trim($description)) > 240
            || mb_strlen(trim($reason)) < 10 || mb_strlen(trim($reason)) > 500) {
            throw ValidationException::withMessages(['pricing' => 'An adjustment must have a non-zero amount, description and review reason.']);
        }

        return DB::transaction(function () use ($quotation, $actor, $amountMinor, $description, $reason, $correlationId): array {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['quotation' => 'Pricing adjustments are only allowed on a draft quotation.']);
            }
            $revision = QuotationRevision::query()->where('quotation_id', $locked->getKey())->where('revision_number', $locked->latest_revision)->lockForUpdate()->firstOrFail();
            $calculation = $revision->snapshot['calculation'] ?? null;
            if ($revision->status !== 'draft' || ! is_array($calculation) || ! is_array($calculation['pricing'] ?? null) || ! is_array($calculation['rate_card'] ?? null)) {
                throw ValidationException::withMessages(['pricing' => 'Run a server-side calculation with an applicable rate card before adjusting the price.']);
            }
            if (isset($calculation['snapshot']['manual_adjustment'])) {
                throw ValidationException::withMessages(['pricing' => 'This draft already has a reviewed manual adjustment. Create a new revision to replace it.']);
            }
            $request = QuoteRequest::query()->whereKey($locked->quote_request_id)
                ->where('provider_organisation_id', $locked->provider_organisation_id)->firstOrFail();
            if (($calculation['snapshot']['request_fingerprint'] ?? null) !== app(QuoteRequestFingerprint::class)->make($request)) {
                throw ValidationException::withMessages(['pricing' => 'The request changed after calculation. Recalculate before adjusting the price.']);
            }
            $inputs = $calculation['pricing_inputs'] ?? [];
            $beforeTotal = $calculation['pricing']['total_minor'];
            unset($inputs['discount_minor'], $inputs['discount_basis_points']);
            $inputs['surcharges'] = $amountMinor > 0 ? ['manual_adjustment' => $amountMinor] : [];
            if ($amountMinor < 0) {
                $inputs['discount_minor'] = abs($amountMinor);
            }
            try {
                $pricing = $this->calculator->handle($calculation['rate_card'], $inputs)->toArray();
            } catch (\InvalidArgumentException|\OverflowException $exception) {
                throw ValidationException::withMessages(['amount_minor' => 'The adjustment cannot be reconciled with this rate card and quotation.']);
            }
            $pricing['lines'] = array_map(static function (array $line) use ($description): array {
                if (in_array($line['code'] ?? null, ['surcharge_manual_adjustment', 'discount'], true)) {
                    $line['description'] = $description;
                }

                return $line;
            }, $pricing['lines']);
            $calculation['pricing'] = $pricing;
            $calculation['pricing_inputs'] = $inputs;
            $calculation['snapshot']['manual_adjustment'] = ['amount_minor' => $amountMinor, 'description' => $description, 'reason' => trim($reason), 'actor_id' => $actor->getKey(), 'recorded_at' => now()->toISOString()];
            $snapshot = $revision->snapshot;
            $snapshot['calculation'] = $calculation;
            $revision->forceFill(['snapshot' => $snapshot])->save();
            $this->audit->handle($locked->provider_organisation_id, $actor->getKey(), 'quotation.pricing.adjusted', 'quotation', $locked->public_id,
                ['total_minor' => $beforeTotal], ['total_minor' => $pricing['total_minor'], 'amount_minor' => $amountMinor, 'currency' => $pricing['currency']], $correlationId, trim($reason));

            return $calculation;
        });
    }
}
