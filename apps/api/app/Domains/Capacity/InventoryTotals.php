<?php

namespace App\Domains\Capacity;

use OverflowException;

/** Calculates exact inventory totals using integer Phase 03 units. */
final class InventoryTotals
{
    /** @param list<array<string, mixed>> $items
     * @return array{item_count:int,total_volume_mm3:int,total_payload_grams:int,volume_complete:bool,payload_complete:bool,largest_item_volume_mm3:?int,heaviest_item_grams:?int,minimum_recommended_crew:int,handling_requirements:list<string>,required_equipment:list<string>,uncertainty_indicators:list<string>}
     */
    public function calculate(array $items): array
    {
        $count = $volume = $weight = 0;
        $volumeComplete = $payloadComplete = true;
        $largest = $heaviest = null;
        $crew = 1;
        $handling = $equipment = $uncertainty = [];
        foreach ($items as $item) {
            $quantity = $this->positive($item, 'quantity');
            $length = $this->positiveOrMissing($item['length_mm'] ?? null, 'length_mm');
            $width = $this->positiveOrMissing($item['width_mm'] ?? null, 'width_mm');
            $height = $this->positiveOrMissing($item['height_mm'] ?? null, 'height_mm');
            $unitWeight = $this->positiveOrMissing($item['unit_weight_grams'] ?? $item['weight_grams'] ?? null, 'weight_grams');
            $itemVolume = null;
            if ($length !== null && $width !== null && $height !== null) {
                $itemVolume = $this->multiply($this->multiply($length, $width), $height);
                $volume = $this->add($volume, $this->multiply($itemVolume, $quantity));
            } else {
                $volumeComplete = false;
                $uncertainty['INVENTORY_MEASUREMENT_UNCERTAIN'] = true;
            }
            if ($unitWeight !== null) {
                $weight = $this->add($weight, $this->multiply($unitWeight, $quantity));
            } else {
                $payloadComplete = false;
                $uncertainty['INVENTORY_MEASUREMENT_UNCERTAIN'] = true;
            }
            $count = $this->add($count, $quantity);
            $snapshot = is_array($item['snapshot'] ?? null) ? $item['snapshot'] : [];
            $crew = max($crew, (int) ($item['minimum_crew_size'] ?? $item['crew_required'] ?? $snapshot['crew_required'] ?? 1));
            if ($itemVolume !== null) {
                $largest = max($largest ?? 0, $itemVolume);
            }
            if ($unitWeight !== null) {
                $heaviest = max($heaviest ?? 0, $unitWeight);
            }
            $flags = array_merge(
                is_array($item['handling_flags'] ?? null) ? $item['handling_flags'] : [],
                is_array($item['handling_requirements'] ?? null) ? $item['handling_requirements'] : [],
                is_array($snapshot['handling_requirements'] ?? null) ? $snapshot['handling_requirements'] : [],
            );
            foreach ($flags as $flag) {
                if (is_string($flag) && $flag !== '') {
                    $handling[$flag] = true;
                }
            }
            $requiredEquipment = $item['required_equipment'] ?? $snapshot['required_equipment'] ?? [];
            foreach (is_array($requiredEquipment) ? $requiredEquipment : [] as $code) {
                if (is_string($code) && $code !== '') {
                    $equipment[$code] = true;
                }
            }
            $measurementSource = $item['measurement_source'] ?? $snapshot['measurement_source'] ?? null;
            if ($measurementSource === 'catalogue_estimate' || ($measurementSource === null && ($item['source'] ?? '') === 'catalogue')) {
                $uncertainty['INVENTORY_MEASUREMENT_UNCERTAIN'] = true;
            }
            if (($item['fragile'] ?? false) === true) {
                $handling['FRAGILE'] = true;
            }
            if (($item['stackable'] ?? false) !== true) {
                $handling['NON_STACKABLE'] = true;
            }
        }

        return ['item_count' => $count, 'total_volume_mm3' => $volume, 'total_payload_grams' => $weight,
            'volume_complete' => $volumeComplete, 'payload_complete' => $payloadComplete,
            'largest_item_volume_mm3' => $largest, 'heaviest_item_grams' => $heaviest,
            'minimum_recommended_crew' => $crew, 'handling_requirements' => array_map('strval', array_keys($handling)),
            'required_equipment' => array_map('strval', array_keys($equipment)),
            'uncertainty_indicators' => array_map('strval', array_keys($uncertainty))];
    }

    /** @param array<string, mixed> $row */
    private function positive(array $row, string $key): int
    {
        $value = $row[$key] ?? null;
        if (! is_int($value) || $value <= 0) {
            throw new \InvalidArgumentException("Inventory {$key} must be a positive integer.");
        }

        return $value;
    }

    private function positiveOrMissing(mixed $value, string $key): ?int
    {
        if ($value === null) {
            return null;
        }
        if (! is_int($value) || $value <= 0) {
            throw new \InvalidArgumentException("Inventory {$key} must be a positive integer when provided.");
        }

        return $value;
    }

    private function multiply(int $left, int $right): int
    {
        if ($right !== 0 && $left > intdiv(PHP_INT_MAX, $right)) {
            throw new OverflowException('Inventory volume or weight exceeds supported integer range.');
        }

        return $left * $right;
    }

    private function add(int $left, int $right): int
    {
        if ($left > PHP_INT_MAX - $right) {
            throw new OverflowException('Inventory total exceeds supported integer range.');
        }

        return $left + $right;
    }
}
