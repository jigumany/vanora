<?php

namespace App\Domains\Intelligence\Actions;

use App\Domains\Intelligence\Services\MatchCatalogueItem;
use App\Models\InventoryAnalysisRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PersistInventorySuggestions
{
    /** @param array<string, mixed> $payload */
    public function handle(InventoryAnalysisRequest $analysis, array $payload, ?string $providerRequestReference, ?int $inputTokens, ?int $outputTokens): string
    {
        return DB::transaction(function () use ($analysis, $payload, $providerRequestReference, $inputTokens, $outputTokens): string {
            $locked = InventoryAnalysisRequest::query()->whereKey($analysis->getKey())->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['cancelled', 'completed', 'requires_review'], true)) {
                return $locked->status;
            }
            $providerImageIds = $locked->images()->pluck('quote_request_images.public_id')->all();
            $duplicateGroupForIndex = [];
            foreach ($payload['possible_duplicates'] as $group) {
                $key = hash('sha256', $locked->public_id.':'.implode(',', $group['item_indexes']));
                foreach ($group['item_indexes'] as $index) {
                    $duplicateGroupForIndex[$index] = $key;
                }
            }
            $matcher = app(MatchCatalogueItem::class);
            foreach ($payload['items'] as $index => $item) {
                $match = $matcher->handle($item['label']);
                $requiresReview = $payload['requires_manual_review'] || $item['requires_review']
                    || $item['recognition_confidence'] !== 'high' || $item['size_class'] === 'oversized'
                    || $item['measurement_estimate'] !== null || count($match->candidatePublicIds) > 1
                    || isset($duplicateGroupForIndex[$index]);
                $reason = $item['review_reason'] ?? null;
                if (isset($duplicateGroupForIndex[$index])) {
                    $reason ??= 'This item may also appear in another photograph.';
                } elseif (count($match->candidatePublicIds) > 1) {
                    $reason ??= 'Choose the best matching catalogue item.';
                } elseif ($item['measurement_estimate'] !== null) {
                    $reason ??= 'AI measurements are unverified; confirm them manually.';
                } elseif ($requiresReview && $reason === null) {
                    $reason = 'Review this recognition before continuing.';
                }
                $locked->suggestions()->create([
                    'provider_organisation_id' => $locked->provider_organisation_id,
                    'quote_request_id' => $locked->quote_request_id,
                    'inventory_item_id' => $match->inventoryItemId,
                    'candidate_item_public_ids' => $match->candidatePublicIds,
                    'label' => $item['label'], 'normalized_label' => MatchCatalogueItem::normalize($item['label']),
                    'category' => $item['category'], 'quantity' => $item['quantity'],
                    'recognition_confidence' => $item['recognition_confidence'], 'size_class' => $item['size_class'],
                    'source_image_public_ids' => array_values(array_intersect($providerImageIds, $item['source_image_ids'])),
                    'handling_flags' => $item['handling_flags'], 'measurement_estimate' => $item['measurement_estimate'],
                    'requires_review' => $requiresReview, 'review_reason' => $reason,
                    'duplicate_group_key' => $duplicateGroupForIndex[$index] ?? null,
                    'status' => 'suggested', 'confirmed' => false,
                ]);
            }
            foreach ($payload['unrecognised_items'] as $entry) {
                $locked->suggestions()->create([
                    'provider_organisation_id' => $locked->provider_organisation_id,
                    'quote_request_id' => $locked->quote_request_id,
                    'inventory_item_id' => null, 'candidate_item_public_ids' => [],
                    'label' => $entry['label'], 'normalized_label' => MatchCatalogueItem::normalize($entry['label']),
                    'category' => null, 'quantity' => 1, 'recognition_confidence' => 'unknown', 'size_class' => null,
                    'source_image_public_ids' => array_values(array_intersect($providerImageIds, $entry['source_image_ids'])),
                    'handling_flags' => [], 'measurement_estimate' => null, 'requires_review' => true,
                    'review_reason' => $entry['reason'], 'duplicate_group_key' => null, 'status' => 'suggested', 'confirmed' => false,
                ]);
            }
            $hasReview = $payload['requires_manual_review'] || $payload['unrecognised_items'] !== []
                || $payload['image_quality_issues'] !== [] || $locked->suggestions()->where('requires_review', true)->exists();
            $status = $hasReview ? 'requires_review' : 'completed';
            $locked->forceFill(['status' => $status, 'completed_at' => now(), 'error_classification' => null,
                'provider_request_reference' => $providerRequestReference, 'input_tokens' => $inputTokens, 'output_tokens' => $outputTokens,
                'result_summary' => ['unrecognised_item_count' => count($payload['unrecognised_items']),
                    'image_quality_issues' => array_map(static fn (array $issue): array => [
                        'image_id' => $issue['image_id'], 'issue' => $issue['issue'],
                    ], $payload['image_quality_issues']),
                    'possible_duplicate_count' => count($payload['possible_duplicates']),
                    'requires_manual_review' => $payload['requires_manual_review']]])->save();
            DB::table('inventory_analysis_usage')->insertOrIgnore([
                'provider_organisation_id' => $locked->provider_organisation_id, 'analysis_request_id' => $locked->getKey(),
                'provider' => $locked->provider, 'model_identifier' => $locked->model_identifier,
                'image_count' => $locked->images()->count(), 'input_tokens' => $inputTokens, 'output_tokens' => $outputTokens,
                'estimated_cost_microusd' => $locked->estimated_cost_microusd, 'outcome' => 'completed', 'recorded_at' => now(),
            ]);
            DB::table('outbox_events')->insert([
                'id' => (string) Str::ulid(), 'event_type' => 'inventory.analysis.completed.v1',
                'aggregate_type' => 'inventory_analysis', 'aggregate_id' => $locked->public_id,
                'organisation_id' => $locked->provider_organisation_id, 'payload_version' => 1,
                'payload' => json_encode(['analysis_id' => $locked->public_id, 'quote_request_id' => $locked->quoteRequest->public_id,
                    'status' => $status, 'suggestion_count' => $locked->suggestions()->count()], JSON_THROW_ON_ERROR),
                'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $status;
        });
    }
}
