<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Http\Resources\Inventory\QuoteRequestItemResource;
use App\Models\InventoryItem;
use App\Models\InventoryVariant;
use App\Models\QuoteRequest;
use App\Models\QuoteRequestItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class QuoteRequestInventoryController
{
    public function add(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit): JsonResponse
    {
        $context = $this->authorizeProviderMutation($request, $permissions);
        $quoteRequest = $this->quote($request, $context);
        $data = $request->validate($this->rules());
        $this->assertGuestProvenance($context, $data);
        if ($context === null && ($data['source'] ?? null) === 'standard'
            && (! isset($data['item_id']) || isset($data['length_mm']) || isset($data['width_mm']) || isset($data['height_mm']) || isset($data['weight_grams']))) {
            abort(422, 'Guest catalogue entries must reference an active item without customer supplied measurement overrides.');
        }
        if ($context === null && isset($data['measurement_source'])
            && $data['measurement_source'] !== (($data['source'] ?? '') === 'standard' ? 'catalogue_estimate' : 'customer_reported')) {
            abort(422, 'Guest measurement provenance must match the selected catalogue or customer reported item source.');
        }
        $item = DB::transaction(function () use ($quoteRequest, $data, $request, $audit): QuoteRequestItem {
            $lockedRequest = $this->lockRequest($quoteRequest);
            $row = $lockedRequest->items()->create($this->snapshot($data));
            $lockedRequest->forceFill(['inventory_confirmed' => false])->save();
            $audit->handle($lockedRequest->provider_organisation_id, $request->user()?->getKey(), 'quote_request.inventory_item.added', 'quote_request', $lockedRequest->public_id,
                null, ['item_id' => $row->public_id, 'snapshot_name' => $row->snapshot_name, 'quantity' => $row->quantity], $request->attributes->get('request_id'));

            return $row;
        });

        return (new QuoteRequestItemResource($item))->response()->setStatusCode(201);
    }

    public function update(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit): QuoteRequestItemResource
    {
        $context = $this->authorizeProviderMutation($request, $permissions);
        $quoteRequest = $this->quote($request, $context);
        $item = (string) $request->route('item');
        $data = $request->validate($this->rules(false));
        $this->assertGuestProvenance($context, $data);
        if ($context === null && ($data['source'] ?? null) === 'standard'
            && (! isset($data['item_id']) || isset($data['length_mm']) || isset($data['width_mm']) || isset($data['height_mm']) || isset($data['weight_grams']))) {
            abort(422, 'Guest catalogue entries must reference an active item without customer supplied measurement overrides.');
        }
        $row = DB::transaction(function () use ($quoteRequest, $item, $data, $audit, $request, $context): QuoteRequestItem {
            $lockedRequest = $this->lockRequest($quoteRequest);
            $row = $lockedRequest->items()->where('public_id', $item)->lockForUpdate()->firstOrFail();
            $defaults = ['item_id' => $row->inventory_item_id ? InventoryItem::query()->whereKey($row->inventory_item_id)->value('public_id') : null,
                'variant_id' => $row->inventory_variant_id ? InventoryVariant::query()->whereKey($row->inventory_variant_id)->value('public_id') : null,
                'name' => $row->snapshot_name, 'source' => $row->source, 'quantity' => $row->quantity,
                'length_mm' => $row->length_mm, 'width_mm' => $row->width_mm, 'height_mm' => $row->height_mm,
                'weight_grams' => $row->weight_grams, 'fragile' => $row->fragile, 'requires_disassembly' => $row->requires_disassembly,
                'measurement_source' => $row->measurement_source, 'stackable' => $row->stackable,
                'restricted_goods' => $row->snapshot['restricted_goods'] ?? false, 'prohibited_goods' => false,
                'handling_requirements' => $row->handling_requirements];
            $resolvedData = array_replace($defaults, $data);
            if ($context === null && (isset($data['length_mm']) || isset($data['width_mm']) || isset($data['height_mm']) || isset($data['weight_grams']))) {
                $resolvedData['source'] = $resolvedData['item_id'] !== null ? 'standard' : 'customer';
                $resolvedData['measurement_source'] = 'customer_reported';
            }
            $before = ['snapshot_name' => $row->snapshot_name, 'quantity' => $row->quantity, 'snapshot' => $row->snapshot];
            $row->update($this->snapshot($resolvedData));
            $lockedRequest->forceFill(['inventory_confirmed' => false])->save();
            $audit->handle($lockedRequest->provider_organisation_id, $request->user()?->getKey(), 'quote_request.inventory_item.updated', 'quote_request', $lockedRequest->public_id,
                $before, ['item_id' => $row->public_id, 'snapshot_name' => $row->snapshot_name, 'quantity' => $row->quantity], $request->attributes->get('request_id'));

            return $row->refresh();
        });

        return new QuoteRequestItemResource($row);
    }

    public function delete(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit): JsonResponse
    {
        $context = $this->authorizeProviderMutation($request, $permissions);
        $quoteRequest = $this->quote($request, $context);
        $item = (string) $request->route('item');
        DB::transaction(function () use ($quoteRequest, $item, $audit, $request): void {
            $lockedRequest = $this->lockRequest($quoteRequest);
            $row = $lockedRequest->items()->where('public_id', $item)->lockForUpdate()->firstOrFail();
            $row->delete();
            $lockedRequest->forceFill(['inventory_confirmed' => false])->save();
            $audit->handle($lockedRequest->provider_organisation_id, $request->user()?->getKey(), 'quote_request.inventory_item.deleted', 'quote_request', $lockedRequest->public_id,
                ['item_id' => $row->public_id, 'snapshot_name' => $row->snapshot_name, 'quantity' => $row->quantity], null, $request->attributes->get('request_id'));
        });

        return response()->json([], 204);
    }

    public function confirm(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit): JsonResponse
    {
        $context = $this->authorizeProviderMutation($request, $permissions);
        $quoteRequest = $this->quote($request, $context);
        $confirmed = DB::transaction(function () use ($quoteRequest, $audit, $request): QuoteRequest {
            $lockedRequest = $this->lockRequest($quoteRequest);
            $itemCount = $lockedRequest->items()->count();
            abort_unless($itemCount > 0, 422);
            $before = ['inventory_confirmed' => $lockedRequest->inventory_confirmed];
            $lockedRequest->forceFill(['inventory_confirmed' => true])->save();
            $audit->handle($lockedRequest->provider_organisation_id, $request->user()?->getKey(), 'quote_request.inventory.confirmed', 'quote_request', $lockedRequest->public_id,
                $before, ['inventory_confirmed' => true, 'item_count' => $itemCount], $request->attributes->get('request_id'));

            return $lockedRequest->load('items');
        });

        return response()->json(['data' => $confirmed])->header('Cache-Control', 'no-store, private');
    }

    private function authorizeProviderMutation(Request $request, OperationalPermissions $permissions): ?TenantContext
    {
        $context = $request->attributes->get(TenantContext::class);
        if ($context instanceof TenantContext) {
            abort_unless($permissions->organisation($context->user, $context, 'organisation.quote-requests.manage'), 403);
        }

        return $context instanceof TenantContext ? $context : null;
    }

    private function quote(Request $request, ?TenantContext $context): QuoteRequest
    {
        $guestRequest = $request->attributes->get(QuoteRequest::class);
        if ($guestRequest instanceof QuoteRequest) {
            abort_unless($request->bearerToken() && ($request->route('request') === $guestRequest->public_id), 404);

            return $guestRequest;
        }
        $quote = $request->route('quote');
        abort_unless($context instanceof TenantContext && is_string($quote), 404);

        return QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $quote)->firstOrFail();
    }

    private function lockRequest(QuoteRequest $request): QuoteRequest
    {
        return QuoteRequest::query()->whereKey($request->getKey())
            ->where('provider_organisation_id', $request->provider_organisation_id)->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $data */
    private function assertGuestProvenance(?TenantContext $context, array $data): void
    {
        if ($context !== null) {
            return;
        }
        abort_if(in_array($data['source'] ?? null, ['operator', 'ai'], true)
            || ($data['measurement_source'] ?? null) === 'operator_measured', 422,
            'Guest users cannot claim operator or AI measurement provenance.');
    }

    /** @return array<string, mixed> */
    private function rules(bool $required = true): array
    {
        return ['item_id' => ['sometimes', 'nullable', 'string'], 'variant_id' => ['sometimes', 'nullable', 'string'],
            'name' => [$required ? 'required' : 'sometimes', 'string', 'max:180'], 'source' => [$required ? 'required' : 'sometimes', 'in:standard,customer,operator'],
            'quantity' => [$required ? 'required' : 'sometimes', 'integer', 'min:1', 'max:10000'], 'length_mm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'width_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'height_mm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:100000000'], 'fragile' => ['sometimes', 'boolean'],
            'stackable' => ['sometimes', 'nullable', 'boolean'], 'restricted_goods' => ['sometimes', 'boolean'],
            'prohibited_goods' => ['sometimes', 'boolean'],
            'measurement_source' => ['sometimes', 'in:catalogue_estimate,customer_reported,operator_measured'],
            'manual_review_required' => ['prohibited'], 'inventory_item_id' => ['prohibited'], 'inventory_variant_id' => ['prohibited'],
            'requires_disassembly' => ['sometimes', 'boolean'], 'handling_requirements' => ['sometimes', 'array', 'max:30'],
            'handling_requirements.*' => ['string', 'max:80']];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function snapshot(array $data): array
    {
        abort_if(($data['prohibited_goods'] ?? false) === true, 422, 'This goods category cannot be transported through Vanora.');
        $item = isset($data['item_id']) ? InventoryItem::query()->where('public_id', $data['item_id'])->where('is_active', true)
            ->whereHas('category', fn ($category) => $category->where('is_active', true))->first() : null;
        $variant = isset($data['variant_id']) ? InventoryVariant::query()->where('public_id', $data['variant_id'])->where('is_active', true)
            ->whereHas('item', fn ($query) => $query->where('is_active', true)->whereHas('category', fn ($category) => $category->where('is_active', true)))->first() : null;
        abort_if(isset($data['item_id']) && ! $item, 422);
        abort_if($item?->prohibited_goods, 422, 'This catalogue item is prohibited.');
        abort_if(isset($data['variant_id']) && ! $variant, 422, 'This catalogue variant is unavailable.');
        abort_if($variant && (! $item || $variant->inventory_item_id !== $item->getKey()), 422);
        $length = $data['length_mm'] ?? $variant->length_mm ?? $item?->length_mm;
        $width = $data['width_mm'] ?? $variant->width_mm ?? $item?->width_mm;
        $height = $data['height_mm'] ?? $variant->height_mm ?? $item?->height_mm;
        $weight = $data['weight_grams'] ?? $variant->weight_grams ?? $item?->weight_grams;
        $restrictedGoods = ($data['restricted_goods'] ?? false) || ($item->restricted_goods ?? false);
        $stackable = $data['stackable'] ?? $item?->stackable;
        $hasMeasuredOverride = isset($data['length_mm']) || isset($data['width_mm']) || isset($data['height_mm']) || isset($data['weight_grams']);
        $measurementSource = $data['measurement_source'] ?? ($item !== null && ! $hasMeasuredOverride
            ? 'catalogue_estimate' : (($data['source'] ?? 'operator') === 'operator' ? 'operator_measured' : 'customer_reported'));
        $snapshot = $item ? ['name' => $variant->name ?? $item->name, 'code' => $variant->code ?? $item->code, 'description' => $item->description,
            'dimensions_mm' => [$length, $width, $height], 'weight_grams' => $weight,
            'fragile' => $item->fragile, 'stackable' => $stackable, 'handling_requirements' => $item->handling_requirements,
            'permitted_orientations' => $item->permitted_orientations, 'crew_required' => $item->crew_required,
            'required_equipment' => $item->required_equipment,
            'restricted_goods' => $restrictedGoods] : [];
        $snapshot['measurement_source'] = $measurementSource;
        $snapshot['variant_name'] = $variant?->name;
        $snapshot['variant_code'] = $variant?->code;

        return ['inventory_item_id' => $item?->getKey(), 'inventory_variant_id' => $variant?->getKey(), 'source' => $data['source'] ?? 'operator',
            'snapshot_code' => $variant->code ?? $item?->code, 'snapshot_name' => $variant->name ?? $item->name ?? $data['name'], 'snapshot' => $snapshot,
            'quantity' => $data['quantity'] ?? 1, 'length_mm' => $length, 'width_mm' => $width,
            'height_mm' => $height, 'weight_grams' => $weight,
            'weight_known' => $weight !== null, 'measurement_source' => $measurementSource,
            'stackable' => $stackable, 'fragile' => $data['fragile'] ?? $item->fragile ?? false,
            'requires_disassembly' => $data['requires_disassembly'] ?? false, 'handling_requirements' => $data['handling_requirements'] ?? $item->handling_requirements ?? [],
            'manual_review_required' => $restrictedGoods];
    }
}
