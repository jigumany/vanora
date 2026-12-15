<?php

use App\Domains\Capacity\AssessLabour;
use App\Domains\Capacity\AssessVehicleCapacity;
use App\Domains\Capacity\InventoryTotals;
use Tests\TestCase;

uses(TestCase::class);

function sofaItem(array $overrides = []): array
{
    return array_merge(['quantity' => 2, 'length_mm' => 1800, 'width_mm' => 800, 'height_mm' => 900,
        'unit_weight_grams' => 35000, 'measurement_source' => 'customer_declared', 'minimum_crew_size' => 2,
        'permitted_orientations' => [[1800, 800, 900], [1800, 900, 800]], 'stackable' => false,
        'fragile' => false, 'handling_flags' => []], $overrides);
}

it('calculates quantity weighted totals with exact millimetre and gram units', function (): void {
    $totals = app(InventoryTotals::class)->calculate([sofaItem()]);
    expect($totals['item_count'])->toBe(2)
        ->and($totals['total_volume_mm3'])->toBe(2 * 1800 * 800 * 900)
        ->and($totals['total_payload_grams'])->toBe(70000)
        ->and($totals['largest_item_volume_mm3'])->toBe(1800 * 800 * 900)
        ->and($totals['heaviest_item_grams'])->toBe(35000)
        ->and($totals['minimum_recommended_crew'])->toBe(2);
});

it('keeps handling notes separate from hard required vehicle equipment', function (): void {
    $totals = app(InventoryTotals::class)->calculate([sofaItem([
        'handling_requirements' => ['fragile', 'team_lift'], 'required_equipment' => ['tail-lift'],
    ])]);
    expect($totals['handling_requirements'])->toContain('fragile', 'team_lift')
        ->and($totals['required_equipment'])->toBe(['tail-lift']);
});

it('rejects inventory quantity multiplication that exceeds integer range', function (): void {
    expect(fn () => app(InventoryTotals::class)->calculate([sofaItem(['length_mm' => 2_000_000_000, 'width_mm' => 2_000_000_000, 'height_mm' => 2_000_000_000])]))
        ->toThrow(OverflowException::class);
});

it('checks individual item orientation, cargo doors, packing factor and payload', function (): void {
    config(['capacity.conservative_packing_percent' => 70]);
    $vehicle = ['capacity_verified' => true, 'internal_length_mm' => 3000, 'internal_width_mm' => 1800,
        'internal_height_mm' => 2000, 'door_width_mm' => 700, 'door_height_mm' => 1000,
        'usable_payload_grams' => 100000, 'equipment_codes' => []];
    $assessment = app(AssessVehicleCapacity::class)->assess($vehicle, [sofaItem()]);
    expect($assessment['status'])->toBe('manual_assessment_required')
        ->and($assessment['uncertainty_indicators'])->toContain('CARGO_DOOR_REVIEW_REQUIRED');

    $tooLarge = app(AssessVehicleCapacity::class)->assess($vehicle, [sofaItem(['quantity' => 1, 'length_mm' => 4000,
        'permitted_orientations' => [[4000, 800, 900]]])]);
    expect($tooLarge['status'])->toBe('unsuitable')->and($tooLarge['reasons'])->toContain('ITEM_DIMENSIONS_EXCEEDED');

    $tooHeavy = app(AssessVehicleCapacity::class)->assess(array_merge($vehicle, ['usable_payload_grams' => 1000]), [sofaItem()]);
    expect($tooHeavy['reasons'])->toContain('VEHICLE_PAYLOAD_EXCEEDED');

    $overpacked = app(AssessVehicleCapacity::class)->assess($vehicle, [sofaItem(['quantity' => 6])]);
    expect($overpacked['reasons'])->toContain('VEHICLE_VOLUME_EXCEEDED');
});

it('only returns a positive indicative result when dimensions, equipment and service type all pass', function (): void {
    $item = sofaItem(['quantity' => 1, 'length_mm' => 1200, 'width_mm' => 500, 'height_mm' => 600,
        'unit_weight_grams' => 20000, 'measurement_source' => 'operator_measured', 'stackable' => true,
        'permitted_orientations' => [[1200, 500, 600]]]);
    $vehicle = ['capacity_verified' => true, 'internal_length_mm' => 3000, 'internal_width_mm' => 1800,
        'internal_height_mm' => 2000, 'door_width_mm' => 900, 'door_height_mm' => 1000,
        'usable_payload_grams' => 100000, 'equipment_codes' => ['tail-lift']];
    $eligible = app(AssessVehicleCapacity::class)->assess($vehicle, [$item], ['tail-lift']);
    expect($eligible['status'])->toBe('suitable_for_indicative_quotation')
        ->and($eligible['payload_utilisation_percent'])->toBe(20);
    $missingEquipment = app(AssessVehicleCapacity::class)->assess($vehicle, [$item], ['tail-lift', 'straps']);
    expect($missingEquipment['reasons'])->toContain('REQUIRED_EQUIPMENT_MISSING');
    $disabledType = app(AssessVehicleCapacity::class)->assess($vehicle, [$item], [], false);
    expect($disabledType['reasons'])->toContain('VEHICLE_TYPE_NOT_ENABLED');
});

it('requires manual assessment for unverified capacity and does not claim schedule availability', function (): void {
    $vehicle = ['capacity_verified' => false, 'internal_length_mm' => null, 'internal_width_mm' => null,
        'internal_height_mm' => null, 'usable_payload_grams' => null];
    $result = app(AssessVehicleCapacity::class)->assess($vehicle, [sofaItem()]);
    expect($result['status'])->toBe('manual_assessment_required')
        ->and($result['manual_assessment_required'])->toBeTrue();
});

it('keeps unknown customer measurements explicit and requires manual review', function (): void {
    $totals = app(InventoryTotals::class)->calculate([sofaItem(['length_mm' => null, 'width_mm' => null, 'height_mm' => null, 'unit_weight_grams' => null])]);
    expect($totals['volume_complete'])->toBeFalse()->and($totals['payload_complete'])->toBeFalse();
    $result = app(AssessVehicleCapacity::class)->assess(['capacity_verified' => true, 'internal_length_mm' => 3000,
        'internal_width_mm' => 1800, 'internal_height_mm' => 2000, 'door_width_mm' => 1000,
        'door_height_mm' => 1200, 'usable_payload_grams' => 100000], [sofaItem(['length_mm' => null, 'width_mm' => null, 'height_mm' => null, 'unit_weight_grams' => null])]);
    expect($result['status'])->toBe('manual_assessment_required')
        ->and($result['uncertainty_indicators'])->toContain('INVENTORY_MEASUREMENT_UNCERTAIN');
});

it('allows a clearly labelled indicative assessment when catalogue estimates are the only uncertainty', function (): void {
    $vehicle = ['capacity_verified' => true, 'internal_length_mm' => 3000, 'internal_width_mm' => 1800,
        'internal_height_mm' => 2000, 'door_width_mm' => 1000, 'door_height_mm' => 1200,
        'usable_payload_grams' => 100000];
    $estimate = sofaItem(['quantity' => 1, 'length_mm' => 1200, 'width_mm' => 500, 'height_mm' => 600,
        'unit_weight_grams' => 20000, 'measurement_source' => 'catalogue_estimate', 'stackable' => true,
        'permitted_orientations' => [[1200, 500, 600]]]);
    $result = app(AssessVehicleCapacity::class)->assess($vehicle, [$estimate]);
    expect($result['status'])->toBe('suitable_for_indicative_quotation')
        ->and($result['uncertainty_indicators'])->toContain('INVENTORY_MEASUREMENT_UNCERTAIN')
        ->and($result['manual_assessment_required'])->toBeFalse();
});

it('returns driver inclusive crew and structured access handling review without lifting certification', function (): void {
    $labour = app(AssessLabour::class)->assess([sofaItem(['minimum_crew_size' => 2])], 2,
        ['stairs' => true, 'floor_level' => 3, 'lift_available' => false, 'parking_available' => true,
            'walking_distance_metres' => 20], ['customer_loading_assistance' => true, 'parking_available' => true,
                'walking_distance_metres' => 10]);
    expect($labour['recommended_crew_size'])->toBe(3)
        ->and($labour['driver_included'])->toBeTrue()
        ->and($labour['additional_loading_assistants'])->toBe(2)
        ->and($labour['manual_assessment_required'])->toBeFalse()
        ->and($labour['customer_assistance_acknowledged'])->toBeTrue();
});
