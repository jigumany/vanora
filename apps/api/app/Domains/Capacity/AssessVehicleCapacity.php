<?php

namespace App\Domains\Capacity;

use InvalidArgumentException;

final class AssessVehicleCapacity
{
    /**
     * @param  array<string, mixed>  $vehicle  actual Phase 03 capacity fields
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $requiredEquipment  stable equipment codes
     * @return array{status:string,suitable:bool,capacity_utilisation_percent:?int,payload_utilisation_percent:?int,reasons:list<string>,uncertainty_indicators:list<string>,manual_assessment_required:bool}
     */
    public function assess(array $vehicle, array $items, array $requiredEquipment = [], bool $serviceVehicleTypeEnabled = true): array
    {
        $reasons = $uncertainty = [];
        $totals = app(InventoryTotals::class)->calculate($items);
        $manualUncertainties = [];
        $volumeComplete = $totals['volume_complete'];
        $payloadComplete = $totals['payload_complete'];
        if (! $totals['volume_complete'] || ! $totals['payload_complete']) {
            $uncertainty[] = 'INVENTORY_MEASUREMENT_UNCERTAIN';
        }
        if (! $serviceVehicleTypeEnabled) {
            $reasons[] = 'VEHICLE_TYPE_NOT_ENABLED';
        }
        foreach ($requiredEquipment as $code) {
            if (! in_array($code, $vehicle['equipment_codes'] ?? [], true)) {
                $reasons[] = 'REQUIRED_EQUIPMENT_MISSING';
            }
        }
        $verified = ($vehicle['capacity_verified'] ?? false) === true;
        if (! $verified) {
            $reasons[] = 'VEHICLE_CAPACITY_UNVERIFIED';
            $uncertainty[] = 'VEHICLE_CAPACITY_UNVERIFIED';
            $manualUncertainties[] = 'VEHICLE_CAPACITY_UNVERIFIED';
        }
        $length = $this->positiveOrNull($vehicle['internal_length_mm'] ?? null);
        $width = $this->positiveOrNull($vehicle['internal_width_mm'] ?? null);
        $height = $this->positiveOrNull($vehicle['internal_height_mm'] ?? null);
        $payload = $this->positiveOrNull($vehicle['usable_payload_grams'] ?? null);
        $doorWidth = $this->positiveOrNull($vehicle['door_width_mm'] ?? null);
        $doorHeight = $this->positiveOrNull($vehicle['door_height_mm'] ?? null);
        if ($length === null || $width === null || $height === null || $payload === null) {
            $uncertainty[] = 'VEHICLE_CAPACITY_UNVERIFIED';
            $manualUncertainties[] = 'VEHICLE_CAPACITY_UNVERIFIED';
        }
        $vehicleVolume = $length !== null && $width !== null && $height !== null
            ? $this->multiply($this->multiply($length, $width), $height) : null;
        $packing = (int) config('capacity.conservative_packing_percent', 70);
        if ($packing < 1 || $packing > 100) {
            throw new InvalidArgumentException('The conservative packing factor must be from 1 through 100 percent.');
        }
        $capacityPercent = $vehicleVolume ? (int) ceil(($totals['total_volume_mm3'] / $vehicleVolume) * 100) : null;
        $volumeLimit = $vehicleVolume === null ? null : intdiv($vehicleVolume, 100) * $packing + intdiv(($vehicleVolume % 100) * $packing, 100);
        if ($volumeLimit !== null && $totals['total_volume_mm3'] > $volumeLimit) {
            $reasons[] = 'VEHICLE_VOLUME_EXCEEDED';
        }
        $payloadPercent = $payload ? (int) ceil(($totals['total_payload_grams'] / $payload) * 100) : null;
        if ($payload !== null && $totals['total_payload_grams'] > $payload) {
            $reasons[] = 'VEHICLE_PAYLOAD_EXCEEDED';
        }

        foreach ($items as $item) {
            if (! $length || ! $width || ! $height) {
                break;
            }
            $snapshot = is_array($item['snapshot'] ?? null) ? $item['snapshot'] : [];
            if (($item['manual_review_required'] ?? false) === true || ($item['restricted_goods'] ?? $snapshot['restricted_goods'] ?? false) === true) {
                $uncertainty[] = 'RESTRICTED_GOODS_REVIEW_REQUIRED';
            }
            $itemLength = $this->positiveOrNull($item['length_mm'] ?? null);
            $itemWidth = $this->positiveOrNull($item['width_mm'] ?? null);
            $itemHeight = $this->positiveOrNull($item['height_mm'] ?? null);
            if ($itemLength === null || $itemWidth === null || $itemHeight === null) {
                $uncertainty[] = 'INVENTORY_MEASUREMENT_UNCERTAIN';
                $volumeComplete = false;

                continue;
            }
            $fits = false;
            $doorFit = false;
            $item['permitted_orientations'] ??= $snapshot['permitted_orientations'] ?? null;
            foreach ($this->orientations($item) as [$a, $b, $c]) {
                if ($a <= $length && $b <= $width && $c <= $height) {
                    $fits = true;
                }
                if ($doorWidth !== null && $doorHeight !== null && $b <= $doorWidth && $c <= $doorHeight) {
                    $doorFit = true;
                }
            }
            if (! $fits) {
                $reasons[] = 'ITEM_DIMENSIONS_EXCEEDED';
            }
            if (! $doorFit) {
                $uncertainty[] = 'CARGO_DOOR_REVIEW_REQUIRED';
            }
            $measurementSource = $item['measurement_source'] ?? $snapshot['measurement_source'] ?? null;
            if ($measurementSource === 'catalogue_estimate'
                || ($measurementSource === null && ($item['source'] ?? '') === 'catalogue')) {
                $uncertainty[] = 'INVENTORY_MEASUREMENT_UNCERTAIN';
            }
            if ($measurementSource === 'customer_reported' || $measurementSource === 'customer_declared') {
                $uncertainty[] = 'INVENTORY_MEASUREMENT_UNCERTAIN';
                $manualUncertainties[] = 'INVENTORY_MEASUREMENT_UNCERTAIN';
            }
            $handling = $item['handling_flags'] ?? $item['handling_requirements'] ?? $snapshot['handling_requirements'] ?? [];
            $stackable = $item['stackable'] ?? $snapshot['stackable'] ?? false;
            if ($handling !== [] || ($item['fragile'] ?? false) || ($item['requires_disassembly'] ?? false) || ! $stackable) {
                $uncertainty[] = 'HANDLING_REVIEW_REQUIRED';
            }
            if (($item['manual_review_required'] ?? false) === true || ($item['restricted_goods'] ?? $snapshot['restricted_goods'] ?? false) === true) {
                $manualUncertainties[] = 'RESTRICTED_GOODS_REVIEW_REQUIRED';
            }
            if (! $doorFit) {
                $manualUncertainties[] = 'CARGO_DOOR_REVIEW_REQUIRED';
            }
            if ($handling !== [] || ($item['fragile'] ?? false) || ($item['requires_disassembly'] ?? false) || ! $stackable) {
                $manualUncertainties[] = 'HANDLING_REVIEW_REQUIRED';
            }
        }
        if (! $volumeComplete || ! $payloadComplete) {
            $manualUncertainties[] = 'INVENTORY_MEASUREMENT_UNCERTAIN';
        }
        $reasons = array_values(array_unique($reasons));
        $uncertainty = array_values(array_unique($uncertainty));
        $manualUncertainties = array_values(array_unique($manualUncertainties));
        $hardReasons = array_diff($reasons, ['VEHICLE_CAPACITY_UNVERIFIED']);
        $manual = $manualUncertainties !== [] || in_array('VEHICLE_CAPACITY_UNVERIFIED', $reasons, true);
        $suitable = $hardReasons === [] && ! $manual;

        return ['status' => $hardReasons !== [] ? 'unsuitable' : ($manual ? 'manual_assessment_required' : 'suitable_for_indicative_quotation'),
            'suitable' => $suitable, 'capacity_utilisation_percent' => $capacityPercent,
            'payload_utilisation_percent' => $payloadPercent, 'reasons' => $reasons,
            'uncertainty_indicators' => $uncertainty, 'manual_assessment_required' => $manual];
    }

    private function positiveOrNull(mixed $value): ?int
    {
        return is_int($value) && $value > 0 ? $value : null;
    }

    private function multiply(int $left, int $right): int
    {
        if ($right !== 0 && $left > intdiv(PHP_INT_MAX, $right)) {
            throw new \OverflowException('Vehicle capacity volume exceeds supported integer range.');
        }

        return $left * $right;
    }

    /** @param array<string, mixed> $item @return list<array{int,int,int}> */
    private function orientations(array $item): array
    {
        $dimensions = [(int) ($item['length_mm'] ?? 0), (int) ($item['width_mm'] ?? 0), (int) ($item['height_mm'] ?? 0)];
        $permitted = $item['permitted_orientations'] ?? null;
        if (is_array($permitted) && $permitted !== [] && is_array(reset($permitted))) {
            $result = [];
            foreach ($permitted as $orientation) {
                if (is_array($orientation) && count($orientation) === 3) {
                    $dimensions = array_map(static fn (mixed $dimension): int => (int) $dimension, array_values($orientation));
                    if (min($dimensions) > 0) {
                        $result[] = $dimensions;
                    }
                }
            }
            if ($result !== []) {
                return $result;
            }
        }
        $upright = [$dimensions, [$dimensions[1], $dimensions[0], $dimensions[2]]];
        $side = [[$dimensions[0], $dimensions[2], $dimensions[1]], [$dimensions[2], $dimensions[0], $dimensions[1]]];
        $flat = [[$dimensions[1], $dimensions[2], $dimensions[0]], [$dimensions[2], $dimensions[1], $dimensions[0]]];
        if (is_array($permitted) && $permitted !== [] && is_string(reset($permitted))) {
            $allowed = [];
            foreach ($permitted as $orientation) {
                if ($orientation === 'upright') {
                    $allowed = [...$allowed, ...$upright];
                }
                if ($orientation === 'side') {
                    $allowed = [...$allowed, ...$side];
                }
                if ($orientation === 'flat') {
                    $allowed = [...$allowed, ...$flat];
                }
            }
            if ($allowed !== []) {
                return array_values(array_unique($allowed, SORT_REGULAR));
            }
        }

        return array_values(array_unique([...$upright, ...$side, ...$flat], SORT_REGULAR));
    }
}
