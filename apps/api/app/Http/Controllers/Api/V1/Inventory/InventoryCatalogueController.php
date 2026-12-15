<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Domains\Audit\RecordAuditEvent;
use App\Http\Controllers\Controller;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class InventoryCatalogueController extends Controller
{
    public function index(): JsonResponse
    {
        $catalogue = Cache::remember('vanora:inventory-catalogue:v1', now()->addMinutes(10), function (): array {
            $categories = InventoryCategory::query()->where('is_active', true)
                ->with(['items' => fn ($query) => $query->where('is_active', true)->where('prohibited_goods', false)->with(['variants' => fn ($variants) => $variants->where('is_active', true)])])
                ->orderBy('display_order')->limit(50)->get();
            $categories->each(static fn (InventoryCategory $category) => $category->setRelation('items', $category->items->take(80)->values()));

            return $categories->map(fn (InventoryCategory $category): array => $this->presentCategory($category))->all();
        });

        return response()->json(['data' => $catalogue])->header('Cache-Control', 'public, max-age=60');
    }

    public function platform(): JsonResponse
    {
        Gate::authorize('viewInventory');
        $categories = InventoryCategory::query()->with('items.variants')->orderBy('display_order')->get();

        return response()->json(['data' => $categories->map(fn (InventoryCategory $category): array => $this->presentCategory($category))->all()]);
    }

    public function createCategory(Request $request, RecordAuditEvent $audit): JsonResponse
    {
        Gate::authorize('manageInventory');
        $data = $request->validate(['code' => ['required', 'string', 'max:64', 'unique:inventory_categories,code'],
            'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:5000'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:100000']]);
        $category = DB::transaction(function () use ($request, $audit, $data): InventoryCategory {
            $entry = InventoryCategory::query()->create($data);
            $audit->handle(null, $request->user()?->getKey(), 'inventory.category.created', 'inventory_category', $entry->public_id,
                null, ['code' => $entry->code, 'name' => $entry->name], $request->attributes->get('request_id'));

            return $entry;
        });
        Cache::forget('vanora:inventory-catalogue:v1');

        return response()->json(['data' => $this->presentCategory($category)], 201);
    }

    public function updateCategory(Request $request, RecordAuditEvent $audit, string $category): JsonResponse
    {
        Gate::authorize('manageInventory');
        $entry = InventoryCategory::query()->where('public_id', $category)->firstOrFail();
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:5000'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:100000'], 'is_active' => ['sometimes', 'boolean']]);
        DB::transaction(function () use ($entry, $data, $request, $audit): void {
            $before = ['name' => $entry->name, 'is_active' => $entry->is_active];
            $entry->update($data);
            $audit->handle(null, $request->user()?->getKey(), 'inventory.category.updated', 'inventory_category', $entry->public_id,
                $before, ['name' => $entry->name, 'is_active' => $entry->is_active], $request->attributes->get('request_id'));
        });
        Cache::forget('vanora:inventory-catalogue:v1');

        return response()->json(['data' => $this->presentCategory($entry->refresh()->load('items.variants'))]);
    }

    public function create(Request $request, RecordAuditEvent $audit): JsonResponse
    {
        Gate::authorize('manageInventory');
        $data = $request->validate(['category_id' => ['required', 'string', 'size:26', 'exists:inventory_categories,public_id'], 'code' => ['required', 'string', 'max:80', 'unique:inventory_items,code'],
            'name' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:5000'],
            'length_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'width_mm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'height_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'weight_grams' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'fragile' => ['sometimes', 'boolean'], 'stackable' => ['sometimes', 'boolean'], 'permitted_orientations' => ['sometimes', 'array', 'max:6'],
            'permitted_orientations.*' => ['string', 'in:upright,side,flat'], 'handling_requirements' => ['sometimes', 'array', 'max:30'],
            'handling_requirements.*' => ['string', 'max:80'], 'required_equipment' => ['sometimes', 'array', 'max:30'],
            'required_equipment.*' => ['string', 'max:80'], 'crew_required' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'disassembly_possible' => ['sometimes', 'boolean'], 'restricted_goods' => ['sometimes', 'boolean'], 'prohibited_goods' => ['sometimes', 'boolean']]);
        $item = DB::transaction(function () use ($data, $request, $audit): InventoryItem {
            $category = InventoryCategory::query()->where('public_id', $data['category_id'])->where('is_active', true)->firstOrFail();
            unset($data['category_id']);
            $entry = InventoryItem::query()->create([...$data, 'category_id' => $category->getKey()]);
            $audit->handle(null, $request->user()?->getKey(), 'inventory.item.created', 'inventory_item', $entry->public_id,
                null, ['code' => $entry->code, 'name' => $entry->name, 'category_id' => $entry->category_id], $request->attributes->get('request_id'));

            return $entry;
        });
        Cache::forget('vanora:inventory-catalogue:v1');

        return response()->json(['data' => $this->presentItem($item->load('variants'))], 201);
    }

    public function update(Request $request, RecordAuditEvent $audit, string $item): JsonResponse
    {
        Gate::authorize('manageInventory');
        $entry = InventoryItem::query()->where('public_id', $item)->firstOrFail();
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'], 'length_mm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'width_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'height_mm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:100000000'], 'fragile' => ['sometimes', 'boolean'],
            'stackable' => ['sometimes', 'boolean'], 'permitted_orientations' => ['sometimes', 'array', 'max:6'],
            'permitted_orientations.*' => ['string', 'in:upright,side,flat'], 'handling_requirements' => ['sometimes', 'array', 'max:30'],
            'handling_requirements.*' => ['string', 'max:80'], 'required_equipment' => ['sometimes', 'array', 'max:30'],
            'required_equipment.*' => ['string', 'max:80'], 'crew_required' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'disassembly_possible' => ['sometimes', 'boolean'], 'restricted_goods' => ['sometimes', 'boolean'], 'prohibited_goods' => ['sometimes', 'boolean']]);
        $before = ['name' => $entry->name, 'is_active' => $entry->is_active, 'dimensions_mm' => [$entry->length_mm, $entry->width_mm, $entry->height_mm], 'weight_grams' => $entry->weight_grams];
        DB::transaction(function () use ($entry, $data, $before, $request, $audit): void {
            $entry->update($data);
            $audit->handle(null, $request->user()?->getKey(), 'inventory.item.updated', 'inventory_item', $entry->public_id,
                $before, ['name' => $entry->name, 'is_active' => $entry->is_active, 'dimensions_mm' => [$entry->length_mm, $entry->width_mm, $entry->height_mm], 'weight_grams' => $entry->weight_grams],
                $request->attributes->get('request_id'));
        });
        Cache::forget('vanora:inventory-catalogue:v1');

        return response()->json(['data' => $this->presentItem($entry->refresh()->load('variants'))]);
    }

    /** @return array<string,mixed> */
    private function presentCategory(InventoryCategory $category): array
    {
        return ['id' => $category->public_id, 'code' => $category->code, 'name' => $category->name, 'description' => $category->description,
            'is_active' => $category->is_active, 'display_order' => $category->display_order,
            'items' => $category->items->map(fn (InventoryItem $item): array => $this->presentItem($item))->all()];
    }

    /** @return array<string,mixed> */
    private function presentItem(InventoryItem $item): array
    {
        return ['id' => $item->public_id, 'code' => $item->code, 'name' => $item->name, 'description' => $item->description,
            'length_mm' => $item->length_mm, 'width_mm' => $item->width_mm, 'height_mm' => $item->height_mm, 'weight_grams' => $item->weight_grams,
            'fragile' => $item->fragile, 'stackable' => $item->stackable, 'permitted_orientations' => $item->permitted_orientations,
            'handling_requirements' => $item->handling_requirements, 'crew_required' => $item->crew_required,
            'required_equipment' => $item->required_equipment,
            'disassembly_possible' => $item->disassembly_possible, 'restricted_goods' => $item->restricted_goods,
            'prohibited_goods' => $item->prohibited_goods, 'is_active' => $item->is_active,
            'variants' => $item->relationLoaded('variants') ? $item->variants->map(static fn ($variant): array => ['id' => $variant->public_id, 'code' => $variant->code,
                'name' => $variant->name, 'length_mm' => $variant->length_mm, 'width_mm' => $variant->width_mm, 'height_mm' => $variant->height_mm,
                'weight_grams' => $variant->weight_grams, 'is_active' => $variant->is_active])->all() : []];
    }
}
