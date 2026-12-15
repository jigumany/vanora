<?php

namespace App\Domains\Capacity;

final class AssessLabour
{
    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $collectionAccess
     * @param  array<string, mixed>  $deliveryAccess
     * @return array{recommended_crew_size:int,driver_included:true,additional_loading_assistants:int,customer_assistance_acknowledged:bool,manual_assessment_required:bool,reasons:list<string>}
     */
    public function assess(array $items, int $serviceMinimumCrew, array $collectionAccess = [], array $deliveryAccess = []): array
    {
        $crew = max(1, $serviceMinimumCrew);
        $reasons = [];
        $stairsAddition = (int) config('capacity.labour.additional_crew_for_stairs', 1);
        if ($stairsAddition < 0 || $stairsAddition > 20) {
            throw new \InvalidArgumentException('The configured stairs crew addition must be between zero and twenty.');
        }
        foreach ($items as $item) {
            $snapshot = is_array($item['snapshot'] ?? null) ? $item['snapshot'] : [];
            $crew = max($crew, (int) ($item['minimum_crew_size'] ?? $item['crew_required'] ?? $snapshot['crew_required'] ?? 1));
            $flags = $item['handling_flags'] ?? $item['handling_requirements'] ?? $snapshot['handling_requirements'] ?? [];
            if (! is_array($flags)) {
                $flags = [];
            }
            if (($item['fragile'] ?? false) === true || in_array('awkward', $flags, true) || in_array('special_handling', $flags, true)) {
                $reasons[] = 'HANDLING_REVIEW_REQUIRED';
            }
            if (($item['measurement_source'] ?? $snapshot['measurement_source'] ?? null) === 'catalogue_estimate'
                || (($item['measurement_source'] ?? $snapshot['measurement_source'] ?? null) === null && ($item['source'] ?? '') === 'catalogue')) {
                $reasons[] = 'INVENTORY_MEASUREMENT_UNCERTAIN';
            }
            $manualWeight = config('capacity.labour.manual_review_item_weight_grams');
            $unitWeight = $item['unit_weight_grams'] ?? $item['weight_grams'] ?? $snapshot['weight_grams'] ?? null;
            if (is_int($manualWeight) && $manualWeight > 0 && is_int($unitWeight) && $unitWeight >= $manualWeight) {
                $reasons[] = 'HEAVY_ITEM_REVIEW_REQUIRED';
            }
        }
        foreach ([$collectionAccess, $deliveryAccess] as $access) {
            if (($access['unknown'] ?? false) === true || ($access['difficult_access'] ?? false) === true) {
                $reasons[] = 'ACCESS_REVIEW_REQUIRED';
            }
            if (! array_key_exists('parking_available', $access) || ! array_key_exists('walking_distance_metres', $access)) {
                $reasons[] = 'ACCESS_REVIEW_REQUIRED';
            }
            if (($access['stairs'] ?? false) === true && ! ($access['lift_available'] ?? false)) {
                $crew += $stairsAddition;
                if (! array_key_exists('floor_level', $access) || $access['floor_level'] === null) {
                    $reasons[] = 'ACCESS_REVIEW_REQUIRED';
                }
            }
            if (($access['lift_available'] ?? false) === true && ($access['lift_suitable'] ?? null) !== true) {
                $reasons[] = 'ACCESS_REVIEW_REQUIRED';
            }
        }
        $crew = max(1, $crew);
        $reasons = array_values(array_unique($reasons));

        return ['recommended_crew_size' => $crew, 'driver_included' => true,
            'additional_loading_assistants' => max(0, $crew - 1),
            'customer_assistance_acknowledged' => ($collectionAccess['customer_loading_assistance'] ?? false) === true || ($deliveryAccess['customer_loading_assistance'] ?? false) === true,
            'manual_assessment_required' => $reasons !== [], 'reasons' => $reasons];
    }
}
