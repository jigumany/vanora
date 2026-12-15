<?php

$manualReviewWeight = env('CAPACITY_MANUAL_REVIEW_ITEM_WEIGHT_GRAMS');

return [
    'conservative_packing_percent' => (int) env('CAPACITY_CONSERVATIVE_PACKING_PERCENT', 70),
    'labour' => [
        'additional_crew_for_stairs' => (int) env('CAPACITY_STAIRS_ADDITIONAL_CREW', 1),
        // Optional provider policy; there is deliberately no universal safe-lifting threshold.
        'manual_review_item_weight_grams' => $manualReviewWeight === null || $manualReviewWeight === '' ? null : (int) $manualReviewWeight,
    ],
];
