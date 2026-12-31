<?php

use App\Domains\Pricing\CalculatePrice;
use App\Domains\Pricing\FixedPriceRoadDistancePolicy;

function pricingCard(string $strategy, array $components = [], array $tax = ['mode' => 'none']): array
{
    return ['strategy' => $strategy, 'currency' => 'GBP', 'components' => $components, 'tax' => $tax, 'minimum_charge_minor' => 0];
}

it('calculates fixed price with integer amounts', function (): void {
    $result = (new CalculatePrice)->handle(pricingCard('fixed', ['base_charge_minor' => 3500, 'vehicle_charge_minor' => 500]), []);
    expect($result->subtotalMinor)->toBe(4000)->and($result->totalMinor)->toBe(4000)->and(count($result->lines))->toBe(2);
});

it('prices the approved 45 pound first item and 15 pound each additional eligible standard item', function (): void {
    $rate = pricingCard('fixed', ['base_charge_minor' => 4500, 'additional_item_charge_minor' => 1500]);
    $calculator = new CalculatePrice;
    expect($calculator->handle($rate, ['eligible_standard_item_count' => 1])->totalMinor)->toBe(4500)
        ->and($calculator->handle($rate, ['eligible_standard_item_count' => 2])->totalMinor)->toBe(6000)
        ->and($calculator->handle($rate, ['eligible_standard_item_count' => 3])->totalMinor)->toBe(7500);
});

it('applies the 10 mile fixed-price road limit without changing geographic coverage rules', function (): void {
    $policy = new FixedPriceRoadDistancePolicy;
    expect($policy->reviewReason('fixed', 16093, 16093))->toBeNull()
        ->and($policy->reviewReason('fixed', 16093, 16094))->toBe('FIXED_PRICE_DISTANCE_LIMIT_EXCEEDED')
        ->and($policy->reviewReason('fixed', 16093, null))->toBe('ROUTE_ESTIMATE_UNAVAILABLE')
        ->and($policy->reviewReason('distance', 16093, 20000))->toBeNull();
});

it('charges exact metres and rounds half up to a penny', function (): void {
    $result = (new CalculatePrice)->handle(pricingCard('distance', ['base_charge_minor' => 1000, 'included_distance_metres' => 500, 'distance_rate_minor_per_km' => 1501]), ['distance_metres' => 1500]);
    expect($result->totalMinor)->toBe(2501)->and($result->lines[1]['net_minor'])->toBe(1501)
        ->and($result->lines[1]['quantity'])->toBe('1')->and($result->lines[1]['unit'])->toBe('km');
});

it('applies hourly minimum duration and loading time', function (): void {
    $result = (new CalculatePrice)->handle(pricingCard('hourly', ['base_charge_minor' => 500, 'hourly_rate_minor' => 3600, 'minimum_duration_minutes' => 60]), ['duration_seconds' => 1800, 'loading_duration_seconds' => 900]);
    expect($result->totalMinor)->toBe(4100)->and($result->lines[1]['metadata']['minimum_seconds'])->toBe(3600);
});

it('applies the approved 120 pound minimum to an hourly job', function (): void {
    $rate = pricingCard('hourly', ['hourly_rate_minor' => 6000, 'minimum_duration_minutes' => 0]);
    $rate['minimum_charge_minor'] = 12000;

    $result = (new CalculatePrice)->handle($rate, ['duration_seconds' => 3600]);

    expect($result->totalMinor)->toBe(12000)
        ->and($result->minimumAdjustmentMinor)->toBe(6000)
        ->and(array_column($result->lines, 'code'))->toContain('time', 'minimum_charge');
});

it('combines explicit hybrid components, access and surcharges', function (): void {
    $result = (new CalculatePrice)->handle(pricingCard('hybrid', ['base_charge_minor' => 1000, 'distance_rate_minor_per_km' => 1000, 'hourly_rate_minor' => 3600, 'assistant_charge_minor' => 2000]), ['distance_metres' => 2500, 'duration_seconds' => 3600, 'assistant_count' => 1, 'access_charges' => ['stairs' => 500], 'surcharges' => ['weekend' => 1000]]);
    expect($result->totalMinor)->toBe(10600)->and(array_sum(array_column($result->lines, 'total_minor')))->toBe(10600)->and(array_column($result->lines, 'code'))->toContain('distance', 'time', 'assistants', 'access_stairs', 'surcharge_weekend');
});

it('uses exact exclusive tax and percentage discount rounding', function (): void {
    $result = (new CalculatePrice)->handle(pricingCard('fixed', ['base_charge_minor' => 1001], ['mode' => 'exclusive', 'rate_basis_points' => 2000]), ['discount_basis_points' => 500]);
    expect($result->discountMinor)->toBe(50)->and($result->subtotalMinor)->toBe(1001)->and($result->taxMinor)->toBe(190)->and($result->totalMinor)->toBe(1141);
});

it('extracts included tax using half-up integer arithmetic', function (): void {
    $result = (new CalculatePrice)->handle(pricingCard('fixed', ['base_charge_minor' => 1001], ['mode' => 'inclusive', 'rate_basis_points' => 2000]), []);
    expect($result->taxMinor)->toBe(167)->and($result->totalMinor)->toBe(1001)->and(array_sum(array_column($result->lines, 'total_minor')))->toBe($result->totalMinor);
});

it('rejects negative components and discounts over subtotal', function (): void {
    $calculator = new CalculatePrice;
    expect(fn () => $calculator->handle(pricingCard('fixed', ['base_charge_minor' => 100]), ['discount_minor' => 101]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $calculator->handle(pricingCard('fixed', ['base_charge_minor' => -1]), []))->toThrow(InvalidArgumentException::class);
});

it('enforces a minimum transport charge before tax', function (): void {
    $card = pricingCard('fixed', ['base_charge_minor' => 400], ['mode' => 'exclusive', 'rate_basis_points' => 2000]);
    $card['minimum_charge_minor'] = 1000;
    $result = (new CalculatePrice)->handle($card, []);
    expect($result->minimumAdjustmentMinor)->toBe(600)->and($result->taxMinor)->toBe(200)->and($result->totalMinor)->toBe(1200);
});

it('prices approach and return mileage, stairs, difficult access, calendar surcharges and disassembly separately', function (): void {
    $result = (new CalculatePrice)->handle(pricingCard('hybrid', [
        'base_charge_minor' => 1000, 'approach_distance_rate_minor_per_km' => 1000,
        'return_distance_rate_minor_per_km' => 500, 'stair_charge_minor_per_floor' => 250,
        'difficult_access_surcharge_minor' => 300, 'same_day_surcharge_minor' => 400,
        'weekend_surcharge_minor' => 600, 'disassembly_charge_minor_per_item' => 350,
    ]), ['distance_metres' => 0, 'duration_seconds' => 0, 'approach_distance_metres' => 5000,
        'return_distance_metres' => 2000, 'chargeable_floor_count' => 2,
        'difficult_access' => true, 'same_day' => true, 'weekend' => true, 'disassembly_item_count' => 2]);

    expect($result->totalMinor)->toBe(9500)
        ->and(array_sum(array_column($result->lines, 'total_minor')))->toBe(9500)
        ->and(array_column($result->lines, 'code'))->toContain('approach_distance', 'return_distance', 'stairs',
            'surcharge_difficult_access', 'surcharge_same_day', 'surcharge_weekend', 'disassembly');
});

it('does not charge assistant labour twice for a fixed strategy', function (): void {
    $result = (new CalculatePrice)->handle(pricingCard('fixed', [
        'base_charge_minor' => 5000, 'assistant_charge_minor' => 2000,
    ]), ['assistant_count' => 2]);

    expect($result->totalMinor)->toBe(5000)->and(array_column($result->lines, 'code'))->not->toContain('assistants');
});
