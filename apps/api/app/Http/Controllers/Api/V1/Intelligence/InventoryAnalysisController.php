<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Intelligence\Actions\ConfirmInventorySuggestions;
use App\Domains\Intelligence\Actions\ResolveQuoteRequestAccess;
use App\Domains\Intelligence\Actions\StartInventoryAnalysis;
use App\Domains\Intelligence\Services\MatchCatalogueItem;
use App\Http\Requests\Api\V1\Intelligence\UpdateInventorySuggestionRequest;
use App\Models\InventoryAnalysisRequest;
use App\Models\InventoryItem;
use App\Models\InventorySuggestion;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InventoryAnalysisController
{
    public function start(Request $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions, StartInventoryAnalysis $start): JsonResponse
    {
        $quote = $access->handle($request, $permissions, true);
        $context = $request->attributes->get(TenantContext::class);
        if ($context instanceof TenantContext) {
            abort_unless($permissions->organisation($context->user, $context, 'organisation.quote-requests.manage'), 403);
        }
        $key = trim((string) $request->header('Idempotency-Key'));
        if ($key === '' || mb_strlen($key) > 128) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Provide a unique analysis request key.']);
        }
        $analysis = $start->handle($quote, $key);

        return response()->json(['data' => $this->analysis($analysis->load(['images', 'suggestions.inventoryItem']))], 202)
            ->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions): JsonResponse
    {
        $quote = $access->handle($request, $permissions);
        $analysis = $this->resolveAnalysis($quote, (string) $request->route('analysis'));

        return response()->json(['data' => $this->analysis($analysis->load(['images', 'suggestions.inventoryItem']))])
            ->header('Cache-Control', 'no-store, private');
    }

    public function updateSuggestion(UpdateInventorySuggestionRequest $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions, RecordAuditEvent $audit): JsonResponse
    {
        $quote = $access->handle($request, $permissions);
        $context = $request->attributes->get(TenantContext::class);
        if ($context instanceof TenantContext) {
            abort_unless($permissions->organisation($context->user, $context, 'organisation.intelligence.review'), 403);
        }
        $analysis = $this->resolveAnalysis($quote, (string) $request->route('analysis'));
        $suggestionId = (string) $request->route('suggestion');
        $data = $request->validated();
        $this->assertOnlyAllowedKeys($request, ['label', 'quantity', 'catalogue_item_id', 'include', 'duplicate_resolution', 'customer_measurements', 'handling_flags']);
        $suggestion = DB::transaction(function () use ($quote, $analysis, $suggestionId, $data, $audit, $request, $context): InventorySuggestion {
            $lockedQuote = QuoteRequest::query()->whereKey($quote->getKey())->lockForUpdate()->firstOrFail();
            $this->assertQuoteWritable($lockedQuote);
            $lockedAnalysis = InventoryAnalysisRequest::query()->whereKey($analysis->getKey())
                ->where('quote_request_id', $lockedQuote->getKey())->lockForUpdate()->firstOrFail();
            $row = $lockedAnalysis->suggestions()->where('public_id', $suggestionId)->lockForUpdate()->firstOrFail();
            abort_if($row->confirmed, 409, 'Confirmed recognition suggestions are immutable. Correct request inventory through its supported workflow.');
            $before = ['quantity' => $row->quantity, 'status' => $row->status];
            $changes = [];
            if (array_key_exists('label', $data)) {
                $changes['label'] = $data['label'];
                $changes['normalized_label'] = MatchCatalogueItem::normalize($data['label']);
            }
            if (array_key_exists('quantity', $data)) {
                $changes['quantity'] = $data['quantity'];
            }
            if (array_key_exists('catalogue_item_id', $data)) {
                $item = $data['catalogue_item_id'] === null ? null : InventoryItem::query()
                    ->where('public_id', $data['catalogue_item_id'])->where('is_active', true)->where('prohibited_goods', false)
                    ->whereHas('category', fn ($query) => $query->where('is_active', true))->firstOrFail();
                if ($item !== null && $row->candidate_item_public_ids !== []
                    && ! in_array($item->public_id, $row->candidate_item_public_ids, true)) {
                    throw ValidationException::withMessages(['catalogue_item_id' => 'Choose a catalogue item suggested for this recognition.']);
                }
                $changes['inventory_item_id'] = $item?->getKey();
                if ($item !== null) {
                    $changes['candidate_item_public_ids'] = [$item->public_id];
                }
            }
            if (array_key_exists('customer_measurements', $data)) {
                $changes['customer_measurements'] = $data['customer_measurements'];
            }
            if (array_key_exists('handling_flags', $data)) {
                $changes['handling_flags'] = array_values(array_unique($data['handling_flags']));
            }
            if (array_key_exists('duplicate_resolution', $data)) {
                $changes['duplicate_resolution'] = $data['duplicate_resolution'];
            }
            $excluded = ($data['include'] ?? true) === false || ($data['duplicate_resolution'] ?? $row->duplicate_resolution) === 'exclude';
            $changes['status'] = $excluded ? 'excluded' : 'suggested';
            if ($context instanceof TenantContext) {
                $changes['reviewed_by_user_id'] = $context->user->getKey();
                $changes['reviewed_at'] = now();
                $changes['requires_review'] = false;
            }
            $row->forceFill($changes)->save();
            $audit->handle($lockedQuote->provider_organisation_id, $request->user()?->getKey(), 'inventory.suggestion.updated', 'quote_request', $lockedQuote->public_id,
                $before, ['suggestion_id' => $row->public_id, 'quantity' => $row->quantity, 'status' => $row->status],
                $request->attributes->get('request_id'));

            return $row->refresh()->load('inventoryItem');
        });

        return response()->json(['data' => $this->suggestion($suggestion)]);
    }

    public function confirm(Request $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions, ConfirmInventorySuggestions $confirm): JsonResponse
    {
        $quote = $access->handle($request, $permissions, true);
        $context = $request->attributes->get(TenantContext::class);
        if ($context instanceof TenantContext) {
            abort_unless($quote->channel !== 'direct', 403, 'The direct customer must confirm their own inventory.');
            abort_unless($permissions->organisation($context->user, $context, 'organisation.intelligence.review'), 403);
        }
        $analysis = $this->resolveAnalysis($quote, (string) $request->route('analysis'));
        $confirmed = $confirm->handle($quote, $analysis, $request->user()?->getKey(), $context instanceof TenantContext ? 'provider_operator' : 'customer',
            $request->attributes->get('request_id'));

        return response()->json(['data' => ['id' => $confirmed->public_id, 'inventory_confirmed' => $confirmed->inventory_confirmed,
            'items' => $confirmed->items->map(static fn ($item): array => ['id' => $item->public_id, 'name' => $item->snapshot_name,
                'quantity' => $item->quantity, 'measurement_source' => $item->measurement_source])]], 200)->header('Cache-Control', 'no-store, private');
    }

    public function cancel(Request $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions, RecordAuditEvent $audit): JsonResponse
    {
        $quote = $access->handle($request, $permissions, true);
        $analysis = $this->resolveAnalysis($quote, (string) $request->route('analysis'));
        DB::transaction(function () use ($quote, $analysis, $audit, $request): void {
            $lockedQuote = QuoteRequest::query()->whereKey($quote->getKey())->lockForUpdate()->firstOrFail();
            $locked = InventoryAnalysisRequest::query()->whereKey($analysis->getKey())->where('quote_request_id', $lockedQuote->getKey())->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['pending', 'preparing_images', 'queued', 'processing'], true), 409);
            $before = $locked->status;
            $locked->forceFill(['status' => 'cancelled', 'completed_at' => now(), 'error_classification' => 'cancelled_by_request'])->save();
            $audit->handle($lockedQuote->provider_organisation_id, $request->user()?->getKey(), 'inventory.analysis.cancelled', 'quote_request', $lockedQuote->public_id,
                ['status' => $before], ['status' => 'cancelled'], $request->attributes->get('request_id'));
        });

        return response()->json(['data' => ['id' => $analysis->public_id, 'status' => 'cancelled']]);
    }

    public function retry(Request $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions, StartInventoryAnalysis $start): JsonResponse
    {
        $quote = $access->handle($request, $permissions, true);
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($context instanceof TenantContext
            && $permissions->organisation($context->user, $context, 'organisation.intelligence.manage'), 403);
        $analysis = $this->resolveAnalysis($quote, (string) $request->route('analysis'));
        abort_unless($analysis->status === 'failed', 409, 'Only a failed inventory analysis can be retried.');
        $retried = $start->handle($quote, 'retry-'.Str::ulid());

        return response()->json(['data' => $this->analysis($retried)], 202)->header('Cache-Control', 'no-store, private');
    }

    private function resolveAnalysis(QuoteRequest $quote, string $publicId): InventoryAnalysisRequest
    {
        return $quote->inventoryAnalyses()->where('public_id', $publicId)->with(['images', 'suggestions.inventoryItem'])->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function analysis(InventoryAnalysisRequest $analysis): array
    {
        return ['id' => $analysis->public_id, 'status' => $analysis->status, 'attempt_count' => $analysis->attempt_count,
            'error_classification' => $analysis->error_classification, 'created_at' => $analysis->created_at?->toIso8601String(),
            'completed_at' => $analysis->completed_at?->toIso8601String(), 'result_summary' => $analysis->result_summary,
            'images' => $analysis->images->map(static fn ($image): array => ['id' => $image->public_id, 'processing_status' => $image->processing_status]),
            'suggestions' => $analysis->suggestions->map(fn (InventorySuggestion $suggestion): array => $this->suggestion($suggestion))];
    }

    /** @return array<string, mixed> */
    private function suggestion(InventorySuggestion $suggestion): array
    {
        return ['id' => $suggestion->public_id, 'label' => $suggestion->label, 'category' => $suggestion->category,
            'quantity' => $suggestion->quantity, 'recognition_confidence' => $suggestion->recognition_confidence,
            'size_class' => $suggestion->size_class, 'source_image_ids' => $suggestion->source_image_public_ids,
            'handling_flags' => $suggestion->handling_flags, 'measurement_estimate' => $suggestion->measurement_estimate,
            'customer_measurements' => $suggestion->customer_measurements, 'requires_review' => $suggestion->requires_review,
            'review_reason' => $suggestion->review_reason, 'duplicate_group' => $suggestion->duplicate_group_key,
            'duplicate_resolution' => $suggestion->duplicate_resolution, 'status' => $suggestion->status,
            'catalogue_item_id' => $suggestion->inventoryItem?->public_id, 'catalogue_item_name' => $suggestion->inventoryItem?->name,
            'candidate_item_ids' => $suggestion->candidate_item_public_ids];
    }

    /** @param list<string> $allowed */
    private function assertOnlyAllowedKeys(Request $request, array $allowed): void
    {
        if (array_diff(array_keys($request->all()), $allowed) !== []) {
            throw ValidationException::withMessages(['request' => 'The request contains unsupported fields.']);
        }
    }

    private function assertQuoteWritable(QuoteRequest $quote): void
    {
        abort_if($quote->inventory_confirmed, 409, 'Confirmed inventory must be reopened through its supported review workflow.');
        abort_if(DB::table('quotations')->where('quote_request_id', $quote->getKey())->exists()
            || DB::table('bookings')->where('quote_request_id', $quote->getKey())->exists(), 409,
            'Inventory is locked after quotation generation.');
    }
}
