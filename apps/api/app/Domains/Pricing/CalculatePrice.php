<?php

namespace App\Domains\Pricing;

use InvalidArgumentException;
use OverflowException;

/** Deterministic, integer-minor-unit pricing; all rational divisions round half-up. */
final class CalculatePrice
{
    public const VERSION = '1.0.0';

    /** @param array{strategy:'fixed'|'distance'|'hourly'|'hybrid',currency:string,components:array<string,int|bool>,tax:array{mode:'none'|'exclusive'|'inclusive',rate_basis_points?:int},minimum_charge_minor?:int} $rateCard
     * @param array<string,mixed> $inputs */
    public function handle(array $rateCard, array $inputs): PricingResult
    {
        $strategy = $rateCard['strategy'];
        $currency = strtoupper($rateCard['currency']);
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Currency must be an ISO 4217 code.');
        }
        $components = $rateCard['components'];
        $lines = [];
        $usedCodes = [];
        $add = function (string $code, string $description, int $amount, string $unit = 'fixed', string $quantity = '1', int $rate = 0, array $metadata = []) use (&$lines, &$usedCodes): void {
            if ($amount < 0) {
                throw new InvalidArgumentException('Components cannot be negative.');
            } if ($amount === 0) {
                return;
            }
            if (isset($usedCodes[$code])) {
                throw new InvalidArgumentException('A pricing component cannot be added more than once.');
            }
            $usedCodes[$code] = true;
            $lines[] = ['code' => $code, 'description' => $description, 'quantity' => $quantity, 'unit' => $unit, 'unit_rate_minor' => $rate === 0 ? $amount : $rate, 'net_minor' => $amount, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => $amount, 'metadata' => $metadata];
        };
        $add('base_service', 'Base service charge', $this->component($components, 'base_charge_minor'));
        $add('vehicle', 'Vehicle charge', $this->component($components, 'vehicle_charge_minor'));
        if ($strategy === 'fixed' && array_key_exists('additional_item_charge_minor', $components)) {
            $eligibleItems = $this->nonNegative($inputs['eligible_standard_item_count'] ?? 0, 'eligible_standard_item_count');
            $additionalItems = max(0, $eligibleItems - 1);
            $itemRate = $this->component($components, 'additional_item_charge_minor');
            $add('additional_standard_items', 'Additional standard items', $this->multiply($additionalItems, $itemRate),
                'item', (string) $additionalItems, $itemRate, ['eligible_standard_item_count' => $eligibleItems]);
        }
        if (in_array($strategy, ['distance', 'hybrid'], true)) {
            $distance = $this->nonNegative($inputs['distance_metres'] ?? null, 'distance_metres');
            $included = $this->component($components, 'included_distance_metres');
            $metres = max(0, $distance - $included);
            $rate = $this->component($components, 'distance_rate_minor_per_km');
            $add('distance', 'Loaded journey distance', $this->roundRatio($this->multiply($metres, $rate), 1000), 'km', $this->decimalQuantity($metres, 1000), $rate, ['distance_metres' => $distance, 'included_metres' => $included]);
        }
        if (in_array($strategy, ['distance', 'hybrid'], true)) {
            foreach ([['approach_distance_metres', 'approach_distance_rate_minor_per_km', 'approach_distance', 'Chargeable approach distance'],
                ['return_distance_metres', 'return_distance_rate_minor_per_km', 'return_distance', 'Chargeable return distance']] as [$distanceKey, $rateKey, $code, $description]) {
                $distance = $this->nonNegative($inputs[$distanceKey] ?? 0, $distanceKey);
                $rate = $this->component($components, $rateKey);
                $add($code, $description, $this->roundRatio($this->multiply($distance, $rate), 1000), 'km', $this->decimalQuantity($distance, 1000), $rate,
                    ['distance_metres' => $distance]);
            }
        }
        if (in_array($strategy, ['hourly', 'hybrid'], true)) {
            $duration = $this->sum([$this->nonNegative($inputs['duration_seconds'] ?? null, 'duration_seconds'), $this->nonNegative($inputs['loading_duration_seconds'] ?? 0, 'loading_duration_seconds'), $this->nonNegative($inputs['unloading_duration_seconds'] ?? 0, 'unloading_duration_seconds')]);
            $minimum = $this->multiply($this->component($components, 'minimum_duration_minutes'), 60);
            $seconds = max($duration, $minimum);
            $rate = $this->component($components, 'hourly_rate_minor');
            $add('time', 'Estimated service time', $this->roundRatio($this->multiply($seconds, $rate), 3600), 'hour', $this->decimalQuantity($seconds, 3600), $rate, ['duration_seconds' => $duration, 'minimum_seconds' => $minimum]);
        }
        $assistants = $this->nonNegative($inputs['assistant_count'] ?? 0, 'assistant_count');
        $assistantRate = $this->component($components, 'assistant_charge_minor');
        if (in_array($strategy, ['hourly', 'hybrid'], true)) {
            $add('assistants', 'Additional loading assistants', $this->multiply($assistants, $assistantRate), 'assistant', (string) $assistants, $assistantRate);
        }
        $floorCount = $this->nonNegative($inputs['chargeable_floor_count'] ?? 0, 'chargeable_floor_count');
        $stairRate = $this->component($components, 'stair_charge_minor_per_floor');
        if (in_array($strategy, ['fixed', 'hybrid'], true)) {
            $add('stairs', 'Stair access charge', $this->multiply($floorCount, $stairRate), 'floor', (string) $floorCount, $stairRate);
        }
        $disassemblyCount = $this->nonNegative($inputs['disassembly_item_count'] ?? 0, 'disassembly_item_count');
        $disassemblyRate = $this->component($components, 'disassembly_charge_minor_per_item');
        if (in_array($strategy, ['fixed', 'hybrid'], true)) {
            $add('disassembly', 'Disassembly charge', $this->multiply($disassemblyCount, $disassemblyRate), 'item', (string) $disassemblyCount, $disassemblyRate);
        }
        foreach (['difficult_access' => 'difficult_access_surcharge_minor', 'same_day' => 'same_day_surcharge_minor',
            'weekend' => 'weekend_surcharge_minor', 'out_of_hours' => 'out_of_hours_surcharge_minor'] as $flag => $component) {
            if (($inputs[$flag] ?? false) === true) {
                $add('surcharge_'.$flag, $this->label($flag).' surcharge', $this->component($components, $component));
            }
        }
        foreach ($inputs['access_charges'] ?? [] as $code => $amount) {
            $normalized = preg_replace('/[^a-z0-9_]/i', '', (string) $code);
            if ($normalized === '') {
                throw new InvalidArgumentException('An access charge requires a stable code.');
            }
            $add('access_'.$normalized, $this->label($normalized), $this->nonNegative($amount, 'access charge'));
        }
        foreach ($inputs['surcharges'] ?? [] as $code => $amount) {
            $normalized = preg_replace('/[^a-z0-9_]/i', '', (string) $code);
            if ($normalized === '') {
                throw new InvalidArgumentException('A surcharge requires a stable code.');
            }
            $add('surcharge_'.$normalized, $this->label($normalized), $this->nonNegative($amount, 'surcharge'));
        }
        $subtotal = $this->sum(array_column($lines, 'net_minor'));
        $discount = $this->nonNegative($inputs['discount_minor'] ?? 0, 'discount_minor');
        $bps = $this->nonNegative($inputs['discount_basis_points'] ?? 0, 'discount_basis_points');
        if ($bps > 10000) {
            throw new InvalidArgumentException('Discount cannot exceed 100 percent.');
        } $discount = $this->sum([$discount, $this->roundRatio($this->multiply($subtotal, $bps), 10000)]);
        if ($discount > $subtotal) {
            throw new InvalidArgumentException('Discount cannot exceed transport subtotal.');
        }
        if ($discount > 0) {
            if (isset($usedCodes['discount'])) {
                throw new InvalidArgumentException('A pricing component cannot be added more than once.');
            }$usedCodes['discount'] = true;
            $lines[] = ['code' => 'discount', 'description' => 'Approved discount', 'quantity' => '1', 'unit' => 'fixed', 'unit_rate_minor' => -$discount, 'net_minor' => -$discount, 'discount_minor' => $discount, 'tax_minor' => 0, 'total_minor' => -$discount, 'metadata' => []];
        }
        $net = $subtotal - $discount;
        $minimum = $this->nonNegative($rateCard['minimum_charge_minor'] ?? 0, 'minimum_charge_minor');
        $minimumAdjustment = max(0, $minimum - $net);
        $add('minimum_charge', 'Minimum charge adjustment', $minimumAdjustment);
        if ($minimumAdjustment > PHP_INT_MAX - $net) {
            throw new OverflowException('Pricing total exceeds integer limits.');
        }
        $taxable = $net + $minimumAdjustment;
        $mode = $rateCard['tax']['mode'];
        $taxRate = $this->nonNegative($rateCard['tax']['rate_basis_points'] ?? 0, 'tax rate');
        if (($mode === 'none' && $taxRate !== 0) || $taxRate > 100000) {
            throw new InvalidArgumentException('Invalid tax configuration.');
        }
        $tax = match ($mode) {
            'exclusive' => $this->roundRatio($this->multiply($taxable, $taxRate), 10000),'inclusive' => $taxRate === 0 ? 0 : $this->roundRatio($this->multiply($taxable, $taxRate), 10000 + $taxRate),default => 0
        };
        $total = $mode === 'inclusive' ? $taxable : $this->sum([$taxable, $tax]);
        if ($tax > 0) {
            if (isset($usedCodes['tax'])) {
                throw new InvalidArgumentException('A pricing component cannot be added more than once.');
            }$usedCodes['tax'] = true;
            $lines[] = ['code' => 'tax', 'description' => $mode === 'inclusive' ? 'Included tax' : 'Configured tax', 'quantity' => '1', 'unit' => 'fixed', 'unit_rate_minor' => $mode === 'inclusive' ? 0 : $tax, 'net_minor' => 0, 'discount_minor' => 0, 'tax_minor' => $tax, 'total_minor' => $mode === 'inclusive' ? 0 : $tax, 'metadata' => ['mode' => $mode, 'rate_basis_points' => $taxRate]];
        }

        return new PricingResult($currency, $lines, $subtotal, $discount, $minimumAdjustment, $tax, $total, self::VERSION, $this->nonNegative($inputs['rate_card_version_id'] ?? 0, 'rate_card_version_id'), array_values($inputs['assumptions'] ?? []), array_values($inputs['manual_review_reasons'] ?? []), $inputs['evaluated_at'] ?? gmdate(DATE_ATOM));
    }

    /** @param array<string,int|bool> $components */
    private function component(array $components, string $key): int
    {
        $v = $components[$key] ?? 0;
        if (! is_int($v) || $v < 0) {
            throw new InvalidArgumentException("Invalid rate component [$key].");
        }

        return $v;
    }

    private function nonNegative(mixed $value, string $key): int
    {
        if (! is_int($value) || $value < 0) {
            throw new InvalidArgumentException("[$key] must be a non-negative integer.");
        }

        return $value;
    }

    private function multiply(int $a, int $b): int
    {
        if ($a !== 0 && $b > intdiv(PHP_INT_MAX, $a)) {
            throw new OverflowException('Pricing exceeds integer limits.');
        }

        return $a * $b;
    }

    private function roundRatio(int $n, int $d): int
    {
        return intdiv($n, $d) + (($n % $d) * 2 >= $d ? 1 : 0);
    }

    private function decimalQuantity(int $value, int $divisor): string
    {
        $whole = intdiv($value, $divisor);
        $fraction = $this->roundRatio(($value % $divisor) * 1000, $divisor);
        if ($fraction === 1000) {
            return (string) ($whole + 1);
        }

        return $fraction === 0 ? (string) $whole : $whole.'.'.rtrim(str_pad((string) $fraction, 3, '0', STR_PAD_LEFT), '0');
    }

    /** @param list<int> $values */
    private function sum(array $values): int
    {
        $sum = 0;
        foreach ($values as $v) {
            if ($v > PHP_INT_MAX - $sum) {
                throw new OverflowException('Pricing total exceeds integer limits.');
            }$sum += $v;
        }

        return $sum;
    }

    private function label(string $code): string
    {
        return ucfirst(str_replace(['_', '-'], ' ', $code));
    }
}
