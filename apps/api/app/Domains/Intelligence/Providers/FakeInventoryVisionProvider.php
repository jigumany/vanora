<?php

namespace App\Domains\Intelligence\Providers;

use App\Domains\Intelligence\Contracts\InventoryVisionProvider;
use App\Domains\Intelligence\DTOs\InventoryVisionRequest;
use App\Domains\Intelligence\DTOs\InventoryVisionResult;

final class FakeInventoryVisionProvider implements InventoryVisionProvider
{
    public function analyse(InventoryVisionRequest $request): InventoryVisionResult
    {
        $scenario = (string) config('intelligence.fake_scenario', 'success');
        if ($scenario === 'timeout') {
            throw new InventoryVisionFailure('provider_timeout', true);
        }
        if ($scenario === 'invalid_response') {
            return new InventoryVisionResult(['items' => [['label' => 'invalid']]], 'fake-invalid');
        }
        $sourceImage = $request->images[0]['id'] ?? null;
        $payload = [
            'schema_version' => '1',
            'items' => $sourceImage === null ? [] : [[
                'label' => 'sofa', 'category' => 'living_room_furniture', 'quantity' => 1,
                'source_image_ids' => [$sourceImage], 'recognition_confidence' => 'medium',
                'size_class' => 'bulky', 'handling_flags' => ['bulky'], 'measurement_estimate' => null,
                'requires_review' => false, 'review_reason' => null,
            ]],
            'unrecognised_items' => [], 'possible_duplicates' => [], 'image_quality_issues' => [], 'requires_manual_review' => false,
        ];

        return new InventoryVisionResult($payload, 'fake-'.substr(hash('sha256', $request->analysisId), 0, 20), 100, 60);
    }
}
