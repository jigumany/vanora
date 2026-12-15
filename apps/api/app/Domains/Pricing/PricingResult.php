<?php

namespace App\Domains\Pricing;

final readonly class PricingResult
{
    /** @param list<array<string, mixed>> $lines @param list<string> $assumptions @param list<string> $manualReviewReasons */
    public function __construct(public string $currency, public array $lines, public int $subtotalMinor, public int $discountMinor, public int $minimumAdjustmentMinor, public int $taxMinor, public int $totalMinor, public string $calculationVersion, public int $rateCardVersionId, public array $assumptions, public array $manualReviewReasons, public string $evaluatedAt) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['currency' => $this->currency, 'lines' => $this->lines, 'subtotal_minor' => $this->subtotalMinor, 'discount_minor' => $this->discountMinor, 'minimum_adjustment_minor' => $this->minimumAdjustmentMinor, 'tax_minor' => $this->taxMinor, 'total_minor' => $this->totalMinor, 'calculation_version' => $this->calculationVersion, 'rate_card_version_id' => $this->rateCardVersionId, 'assumptions' => $this->assumptions, 'manual_review_reasons' => $this->manualReviewReasons, 'evaluated_at' => $this->evaluatedAt];
    }
}
