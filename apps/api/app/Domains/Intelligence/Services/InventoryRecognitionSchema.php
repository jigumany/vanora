<?php

namespace App\Domains\Intelligence\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class InventoryRecognitionSchema
{
    /** @return array<string, mixed> */
    public static function jsonSchema(): array
    {
        $nullableText = ['type' => ['string', 'null'], 'maxLength' => 120];
        $imageIds = ['type' => 'array', 'minItems' => 1, 'maxItems' => 10, 'items' => ['type' => 'string', 'maxLength' => 26]];
        $item = [
            'type' => 'object', 'additionalProperties' => false,
            'required' => ['label', 'category', 'quantity', 'source_image_ids', 'recognition_confidence', 'size_class', 'handling_flags', 'measurement_estimate', 'requires_review', 'review_reason'],
            'properties' => [
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180], 'category' => $nullableText,
                'quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10000], 'source_image_ids' => $imageIds,
                'recognition_confidence' => ['type' => 'string', 'enum' => ['high', 'medium', 'low', 'unknown']],
                'size_class' => ['type' => ['string', 'null'], 'enum' => ['compact', 'standard', 'bulky', 'oversized', 'unknown', null]],
                'handling_flags' => ['type' => 'array', 'maxItems' => 8, 'items' => ['type' => 'string', 'enum' => ['fragile', 'bulky', 'heavy', 'disassembly', 'unknown']]],
                'measurement_estimate' => ['type' => ['object', 'null'], 'additionalProperties' => false,
                    'required' => ['length_mm', 'width_mm', 'height_mm', 'weight_grams'],
                    'properties' => ['length_mm' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 100000],
                        'width_mm' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 100000],
                        'height_mm' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 100000],
                        'weight_grams' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 100000000]]],
                'requires_review' => ['type' => 'boolean'], 'review_reason' => $nullableText,
            ],
        ];
        $unrecognised = ['type' => 'object', 'additionalProperties' => false, 'required' => ['label', 'source_image_ids', 'reason'],
            'properties' => ['label' => ['type' => 'string', 'maxLength' => 180], 'source_image_ids' => $imageIds, 'reason' => ['type' => 'string', 'maxLength' => 180]]];
        $quality = ['type' => 'object', 'additionalProperties' => false, 'required' => ['image_id', 'issue'],
            'properties' => ['image_id' => ['type' => 'string', 'maxLength' => 26], 'issue' => ['type' => 'string', 'enum' => ['blurry', 'dark', 'occluded', 'too_distant', 'other']]]];

        return ['type' => 'object', 'additionalProperties' => false,
            'required' => ['schema_version', 'items', 'unrecognised_items', 'possible_duplicates', 'image_quality_issues', 'requires_manual_review'],
            'properties' => ['schema_version' => ['type' => 'string', 'enum' => ['1']],
                'items' => ['type' => 'array', 'maxItems' => 100, 'items' => $item],
                'unrecognised_items' => ['type' => 'array', 'maxItems' => 40, 'items' => $unrecognised],
                'possible_duplicates' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'object', 'additionalProperties' => false,
                    'required' => ['item_indexes', 'reason'], 'properties' => ['item_indexes' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 20, 'items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 99]], 'reason' => ['type' => 'string', 'maxLength' => 180]]]],
                'image_quality_issues' => ['type' => 'array', 'maxItems' => 10, 'items' => $quality],
                'requires_manual_review' => ['type' => 'boolean']]];
    }

    /** @param array<string, mixed> $payload @param array<int, string> $allowedImageIds @return array<string, mixed> */
    public static function validate(array $payload, array $allowedImageIds): array
    {
        if (array_diff(array_keys($payload), ['schema_version', 'items', 'unrecognised_items', 'possible_duplicates', 'image_quality_issues', 'requires_manual_review']) !== []) {
            throw ValidationException::withMessages(['analysis' => 'The recognition response contained unsupported fields.']);
        }
        $validator = Validator::make($payload, [
            'schema_version' => ['required', 'in:1'],
            'items' => ['present', 'array', 'max:100'],
            'items.*' => ['required', 'array:label,category,quantity,source_image_ids,recognition_confidence,size_class,handling_flags,measurement_estimate,requires_review,review_reason'],
            'items.*.label' => ['required', 'string', 'min:1', 'max:180'], 'items.*.category' => ['present', 'nullable', 'string', 'max:120'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'], 'items.*.source_image_ids' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.source_image_ids.*' => ['required', 'string', 'in:'.implode(',', $allowedImageIds)],
            'items.*.recognition_confidence' => ['required', 'in:high,medium,low,unknown'],
            'items.*.size_class' => ['present', 'nullable', 'in:compact,standard,bulky,oversized,unknown'],
            'items.*.handling_flags' => ['required', 'array', 'max:8'], 'items.*.handling_flags.*' => ['in:fragile,bulky,heavy,disassembly,unknown'],
            'items.*.measurement_estimate' => ['present', 'nullable', 'array:length_mm,width_mm,height_mm,weight_grams'],
            'items.*.measurement_estimate.length_mm' => ['required_with:items.*.measurement_estimate', 'nullable', 'integer', 'min:1', 'max:100000'],
            'items.*.measurement_estimate.width_mm' => ['required_with:items.*.measurement_estimate', 'nullable', 'integer', 'min:1', 'max:100000'],
            'items.*.measurement_estimate.height_mm' => ['required_with:items.*.measurement_estimate', 'nullable', 'integer', 'min:1', 'max:100000'],
            'items.*.measurement_estimate.weight_grams' => ['required_with:items.*.measurement_estimate', 'nullable', 'integer', 'min:1', 'max:100000000'],
            'items.*.requires_review' => ['required', 'boolean'], 'items.*.review_reason' => ['present', 'nullable', 'string', 'max:120'],
            'unrecognised_items' => ['present', 'array', 'max:40'], 'unrecognised_items.*' => ['required', 'array:label,source_image_ids,reason'],
            'unrecognised_items.*.label' => ['required', 'string', 'min:1', 'max:180'], 'unrecognised_items.*.source_image_ids' => ['required', 'array', 'min:1', 'max:10'],
            'unrecognised_items.*.source_image_ids.*' => ['required', 'string', 'in:'.implode(',', $allowedImageIds)], 'unrecognised_items.*.reason' => ['required', 'string', 'max:180'],
            'possible_duplicates' => ['present', 'array', 'max:100'], 'possible_duplicates.*' => ['required', 'array:item_indexes,reason'],
            'possible_duplicates.*.item_indexes' => ['required', 'array', 'min:2', 'max:20'], 'possible_duplicates.*.item_indexes.*' => ['required', 'integer', 'min:0', 'max:99'],
            'possible_duplicates.*.reason' => ['required', 'string', 'max:180'],
            'image_quality_issues' => ['present', 'array', 'max:10'], 'image_quality_issues.*' => ['required', 'array:image_id,issue'],
            'image_quality_issues.*.image_id' => ['required', 'string', 'in:'.implode(',', $allowedImageIds)], 'image_quality_issues.*.issue' => ['required', 'in:blurry,dark,occluded,too_distant,other'],
            'requires_manual_review' => ['required', 'boolean'],
        ]);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        foreach ($payload['items'] as $index => $item) {
            if (! is_array($item) || ! is_array($item['source_image_ids'] ?? null)) {
                throw ValidationException::withMessages(["items.$index.source_image_ids" => 'The recognition response is invalid.']);
            }
            self::assertImageReferences($item['source_image_ids'], $allowedImageIds, "items.$index.source_image_ids");
        }
        foreach ($payload['unrecognised_items'] as $index => $entry) {
            if (! is_array($entry) || array_diff(array_keys($entry), ['label', 'source_image_ids', 'reason']) !== []
                || ! is_string($entry['label'] ?? null) || ! is_array($entry['source_image_ids'] ?? null)
                || ! is_string($entry['reason'] ?? null) || count($entry['source_image_ids']) > 10) {
                throw ValidationException::withMessages(["unrecognised_items.$index" => 'The recognition response is invalid.']);
            }
            self::assertImageReferences($entry['source_image_ids'], $allowedImageIds, "unrecognised_items.$index.source_image_ids");
        }
        $duplicateIndexes = [];
        foreach ($payload['possible_duplicates'] as $index => $group) {
            if (! is_array($group) || array_diff(array_keys($group), ['item_indexes', 'reason']) !== []
                || ! is_array($group['item_indexes'] ?? null) || count($group['item_indexes']) < 2
                || ! is_string($group['reason'] ?? null)) {
                throw ValidationException::withMessages(["possible_duplicates.$index" => 'The recognition response is invalid.']);
            }
            foreach ($group['item_indexes'] as $itemIndex) {
                if (! is_int($itemIndex) || ! array_key_exists($itemIndex, $payload['items']) || isset($duplicateIndexes[$itemIndex])) {
                    throw ValidationException::withMessages(["possible_duplicates.$index.item_indexes" => 'A duplicate reference is invalid.']);
                }
                $duplicateIndexes[$itemIndex] = true;
            }
        }
        foreach ($payload['image_quality_issues'] as $index => $issue) {
            if (! is_array($issue) || array_diff(array_keys($issue), ['image_id', 'issue']) !== []
                || ! in_array($issue['image_id'] ?? null, $allowedImageIds, true)
                || ! in_array($issue['issue'] ?? null, ['blurry', 'dark', 'occluded', 'too_distant', 'other'], true)) {
                throw ValidationException::withMessages(["image_quality_issues.$index" => 'An image quality reference is invalid.']);
            }
        }

        return $payload;
    }

    /** @param array<int, mixed> $references @param array<int, string> $allowed @param non-empty-string $key */
    private static function assertImageReferences(array $references, array $allowed, string $key): void
    {
        foreach ($references as $reference) {
            if (! is_string($reference) || ! in_array($reference, $allowed, true)) {
                throw ValidationException::withMessages([$key => 'The recognition response referenced an unknown image.']);
            }
        }
    }
}
