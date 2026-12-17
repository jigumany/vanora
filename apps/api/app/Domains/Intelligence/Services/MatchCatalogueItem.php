<?php

namespace App\Domains\Intelligence\Services;

use App\Domains\Intelligence\DTOs\CatalogueMatch;
use App\Models\InventoryItem;
use App\Models\InventoryItemAlias;
use Illuminate\Support\Str;

final class MatchCatalogueItem
{
    /**
     * @return CatalogueMatch A unique match or public IDs for human disambiguation.
     */
    public function handle(string $label): CatalogueMatch
    {
        $normalized = self::normalize($label);
        $canonical = config('intelligence.synonyms.'.$normalized);
        $targets = array_values(array_unique(array_filter([$normalized, is_string($canonical) ? self::normalize($canonical) : null])));
        $items = InventoryItem::query()->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))->with('variants')->get();
        $aliases = InventoryItemAlias::query()->get(['inventory_item_id', 'normalized_alias'])->groupBy('inventory_item_id');

        $exact = $items->filter(function (InventoryItem $item) use ($targets, $aliases): bool {
            $names = [self::normalize($item->name), self::normalize($item->code)];
            foreach ($item->variants as $variant) {
                if ($variant->is_active) {
                    $names[] = self::normalize($variant->name);
                    $names[] = self::normalize($variant->code);
                }
            }
            if ($aliases->has($item->getKey())) {
                $names = array_merge($names, $aliases->get($item->getKey())->pluck('normalized_alias')->all());
            }

            return array_intersect($targets, $names) !== [];
        })->unique('id')->values();

        if ($exact->count() === 1) {
            return new CatalogueMatch($exact->first()->getKey(), [$exact->first()->public_id]);
        }
        if ($exact->count() > 1) {
            return new CatalogueMatch(null, $exact->pluck('public_id')->all());
        }

        $scored = $items->map(function (InventoryItem $item) use ($targets): array {
            $score = 0.0;
            foreach ($targets as $target) {
                similar_text($target, self::normalize($item->name), $candidate);
                $score = max($score, $candidate);
            }

            return ['item' => $item, 'score' => $score];
        })->filter(fn (array $candidate): bool => $candidate['score'] >= 88)
            ->sortByDesc('score')->values();
        if ($scored->isEmpty()) {
            return new CatalogueMatch(null);
        }
        $best = (float) $scored->first()['score'];
        $matches = $scored->filter(fn (array $candidate): bool => (float) $candidate['score'] === $best)->pluck('item')->values();

        return $matches->count() === 1
            ? new CatalogueMatch($matches->first()->getKey(), [$matches->first()->public_id])
            : new CatalogueMatch(null, $matches->pluck('public_id')->all());
    }

    public static function normalize(string $value): string
    {
        $value = Str::ascii(mb_strtolower(trim($value)));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $value));
    }
}
