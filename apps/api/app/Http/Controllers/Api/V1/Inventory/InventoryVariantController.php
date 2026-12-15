<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Domains\Audit\RecordAuditEvent;
use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\InventoryVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class InventoryVariantController extends Controller
{
    public function store(Request $request, RecordAuditEvent $audit, string $item): JsonResponse
    {
        Gate::authorize('manageInventory');
        $parent = InventoryItem::query()->where('public_id', $item)->where('is_active', true)->firstOrFail();
        $data = $request->validate(['code' => ['required', 'string', 'max:80', 'unique:inventory_variants,code'], 'name' => ['required', 'string', 'max:120'],
            'length_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'width_mm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'height_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'weight_grams' => ['nullable', 'integer', 'min:1', 'max:100000000']]);
        $variant = DB::transaction(function () use ($parent, $data, $request, $audit): InventoryVariant {
            $entry = $parent->variants()->create($data);
            $audit->handle(null, $request->user()?->getKey(), 'inventory.variant.created', 'inventory_variant', $entry->public_id,
                null, ['item_id' => $parent->public_id, 'code' => $entry->code, 'name' => $entry->name], $request->attributes->get('request_id'));

            return $entry;
        });
        Cache::forget('vanora:inventory-catalogue:v1');

        return response()->json(['data' => $this->present($variant)], 201);
    }

    public function update(Request $request, RecordAuditEvent $audit, string $variant): JsonResponse
    {
        Gate::authorize('manageInventory');
        $entry = InventoryVariant::query()->where('public_id', $variant)->firstOrFail();
        $before = ['name' => $entry->name, 'is_active' => $entry->is_active,
            'dimensions_mm' => [$entry->length_mm, $entry->width_mm, $entry->height_mm], 'weight_grams' => $entry->weight_grams];
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:120'], 'length_mm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'width_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'height_mm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:100000000'], 'is_active' => ['sometimes', 'boolean']]);
        DB::transaction(function () use ($entry, $data, $before, $request, $audit): void {
            $entry->update($data);
            $audit->handle(null, $request->user()?->getKey(), 'inventory.variant.updated', 'inventory_variant', $entry->public_id,
                $before, ['name' => $entry->name, 'is_active' => $entry->is_active,
                    'dimensions_mm' => [$entry->length_mm, $entry->width_mm, $entry->height_mm], 'weight_grams' => $entry->weight_grams],
                $request->attributes->get('request_id'));
        });
        Cache::forget('vanora:inventory-catalogue:v1');

        return response()->json(['data' => $this->present($entry->refresh())]);
    }

    /** @return array<string,mixed> */
    private function present(InventoryVariant $variant): array
    {
        return ['id' => $variant->public_id, 'code' => $variant->code, 'name' => $variant->name,
            'length_mm' => $variant->length_mm, 'width_mm' => $variant->width_mm, 'height_mm' => $variant->height_mm,
            'weight_grams' => $variant->weight_grams, 'is_active' => $variant->is_active];
    }
}
