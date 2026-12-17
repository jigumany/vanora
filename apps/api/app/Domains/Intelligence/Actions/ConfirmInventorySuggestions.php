<?php

namespace App\Domains\Intelligence\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\InventoryAnalysisRequest;
use App\Models\InventoryItem;
use App\Models\QuoteRequest;
use App\Models\QuoteRequestItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ConfirmInventorySuggestions
{
    public function handle(QuoteRequest $quote, InventoryAnalysisRequest $analysis, ?int $actorId, string $actorType, ?string $correlationId): QuoteRequest
    {
        return DB::transaction(function () use ($quote, $analysis, $actorId, $actorType, $correlationId): QuoteRequest {
            $lockedQuote = QuoteRequest::query()->whereKey($quote->getKey())
                ->where('provider_organisation_id', $quote->provider_organisation_id)->lockForUpdate()->firstOrFail();
            $lockedAnalysis = InventoryAnalysisRequest::query()->whereKey($analysis->getKey())
                ->where('provider_organisation_id', $lockedQuote->provider_organisation_id)
                ->where('quote_request_id', $lockedQuote->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedQuote->inventory_confirmed && $lockedAnalysis->suggestions()->where('confirmed', false)->doesntExist()) {
                return $lockedQuote->load('items');
            }
            if (! in_array($lockedAnalysis->status, ['completed', 'requires_review'], true)) {
                throw ValidationException::withMessages(['analysis' => 'Wait for inventory recognition to finish before confirming suggestions.']);
            }
            if ($lockedQuote->inventory_confirmed || DB::table('quotations')->where('quote_request_id', $lockedQuote->getKey())->exists()
                || DB::table('bookings')->where('quote_request_id', $lockedQuote->getKey())->exists()) {
                throw ValidationException::withMessages(['inventory' => 'Inventory is locked after confirmation or quotation generation.']);
            }
            $suggestions = $lockedAnalysis->suggestions()->lockForUpdate()->orderBy('id')->get();
            if ($suggestions->isEmpty() && $lockedQuote->items()->doesntExist()) {
                throw ValidationException::withMessages(['inventory' => 'Add or confirm at least one inventory item before continuing.']);
            }
            foreach ($suggestions->whereNotNull('duplicate_group_key')->groupBy('duplicate_group_key') as $group) {
                if ($group->contains(fn ($suggestion): bool => $suggestion->duplicate_resolution === null)) {
                    throw ValidationException::withMessages(['suggestions' => 'Resolve possible duplicate items before confirming inventory.']);
                }
                $included = $group->where('status', 'suggested')->where('duplicate_resolution', 'same_item');
                if ($included->pluck('inventory_item_id')->unique()->count() > 1) {
                    throw ValidationException::withMessages(['suggestions' => 'Matching duplicate rows must use the same catalogue item.']);
                }
                if ($included->pluck('customer_measurements')->filter()->unique()->count() > 1) {
                    throw ValidationException::withMessages(['suggestions' => 'Matching duplicate rows must use the same confirmed measurements.']);
                }
            }

            $processedGroups = [];
            $created = 0;
            foreach ($suggestions as $suggestion) {
                if ($suggestion->confirmed) {
                    continue;
                }
                if ($suggestion->status === 'excluded' || $suggestion->duplicate_resolution === 'exclude') {
                    continue;
                }
                if ($suggestion->duplicate_group_key !== null && $suggestion->duplicate_resolution === 'same_item') {
                    if (isset($processedGroups[$suggestion->duplicate_group_key])) {
                        continue;
                    }
                    $processedGroups[$suggestion->duplicate_group_key] = true;
                    // When several photographs show the same object, summing view-level counts
                    // would double-count it. Keep the highest reviewed count for that group.
                    $suggestion->quantity = $suggestions->where('duplicate_group_key', $suggestion->duplicate_group_key)
                        ->where('status', 'suggested')->where('duplicate_resolution', 'same_item')->max('quantity');
                }
                $item = $suggestion->inventory_item_id === null ? null : InventoryItem::query()->whereKey($suggestion->inventory_item_id)
                    ->where('is_active', true)->whereHas('category', fn ($query) => $query->where('is_active', true))->first();
                if ($suggestion->inventory_item_id !== null && $item === null) {
                    throw ValidationException::withMessages(['suggestions' => 'A selected catalogue item is no longer available. Review the suggestion before confirming.']);
                }
                if ($item !== null && $item->prohibited_goods) {
                    throw ValidationException::withMessages(['suggestions' => 'A prohibited item cannot be included in this transport request.']);
                }
                $measurements = is_array($suggestion->customer_measurements) ? $suggestion->customer_measurements : [];
                $measurements = array_filter($measurements, static fn (mixed $value): bool => $value !== null);
                $length = array_key_exists('length_mm', $measurements) ? $measurements['length_mm'] : ($measurements === [] ? $item?->length_mm : null);
                $width = array_key_exists('width_mm', $measurements) ? $measurements['width_mm'] : ($measurements === [] ? $item?->width_mm : null);
                $height = array_key_exists('height_mm', $measurements) ? $measurements['height_mm'] : ($measurements === [] ? $item?->height_mm : null);
                $weight = array_key_exists('weight_grams', $measurements) ? $measurements['weight_grams'] : ($measurements === [] ? $item?->weight_grams : null);
                $measurementSource = $measurements !== [] ? 'customer_reported' : ($item !== null ? 'catalogue_estimate' : 'unknown');
                $measurementProvenance = [];
                foreach (['length_mm', 'width_mm', 'height_mm', 'weight_grams'] as $field) {
                    $measurementProvenance[$field] = isset($measurements[$field])
                        ? 'customer_reported'
                        : ($measurements === [] && $item !== null ? 'catalogue_estimate' : 'unknown');
                }
                $handling = array_values(array_unique(array_merge(
                    $item === null ? [] : $item->handling_requirements,
                    $suggestion->handling_flags ?? [],
                )));
                $fragile = ($item !== null && $item->fragile) || in_array('fragile', $suggestion->handling_flags ?? [], true);
                $disassembly = in_array('disassembly', $suggestion->handling_flags ?? [], true);
                $snapshot = [
                    'name' => $item === null ? $suggestion->label : $item->name,
                    'code' => $item === null ? null : $item->code,
                    'dimensions_mm' => [$length, $width, $height], 'weight_grams' => $weight,
                    'measurement_provenance' => $measurementProvenance,
                    'fragile' => $fragile, 'stackable' => $item === null ? null : $item->stackable,
                    'measurement_source' => $measurementSource,
                    'permitted_orientations' => $item === null ? [] : $item->permitted_orientations,
                    'crew_required' => $item === null ? 1 : $item->crew_required,
                    'required_equipment' => $item === null ? [] : $item->required_equipment,
                    'handling_requirements' => $handling,
                    'restricted_goods' => $item !== null && $item->restricted_goods,
                    'disassembly_possible' => $item !== null && $item->disassembly_possible,
                    'inventory_capture' => 'customer_confirmed_ai_suggestion',
                ];
                QuoteRequestItem::query()->create([
                    'quote_request_id' => $lockedQuote->getKey(), 'inventory_item_id' => $item?->getKey(),
                    'inventory_variant_id' => null, 'source' => $item === null ? 'customer' : 'standard',
                    'snapshot_code' => $item === null ? null : $item->code,
                    'snapshot_name' => $item === null ? $suggestion->label : $item->name,
                    'snapshot' => $snapshot, 'quantity' => $suggestion->quantity,
                    'length_mm' => $length, 'width_mm' => $width, 'height_mm' => $height,
                    'weight_grams' => $weight, 'weight_known' => $weight !== null,
                    'measurement_source' => $measurementSource, 'stackable' => $item?->stackable,
                    'fragile' => $fragile, 'requires_disassembly' => $disassembly,
                    'handling_requirements' => $handling, 'manual_review_required' => $suggestion->requires_review,
                ]);
                $created++;
            }
            $totalItems = $lockedQuote->items()->count();
            if ($totalItems < 1) {
                throw ValidationException::withMessages(['inventory' => 'Keep at least one item in the quotation inventory.']);
            }
            $lockedQuote->forceFill(['inventory_confirmed' => true])->save();
            $suggestions->each(fn ($suggestion) => $suggestion->forceFill(['confirmed' => true])->save());
            app(RecordAuditEvent::class)->handle($lockedQuote->provider_organisation_id, $actorId,
                'quote_request.inventory.ai_confirmed', 'quote_request', $lockedQuote->public_id,
                ['inventory_confirmed' => false], ['inventory_confirmed' => true, 'new_item_count' => $created, 'actor_type' => $actorType], $correlationId);
            DB::table('outbox_events')->insert([
                'id' => (string) Str::ulid(), 'event_type' => 'inventory.confirmed.v1', 'aggregate_type' => 'quote_request',
                'aggregate_id' => $lockedQuote->public_id, 'organisation_id' => $lockedQuote->provider_organisation_id,
                'payload_version' => 1, 'payload' => json_encode(['quote_request_id' => $lockedQuote->public_id,
                    'inventory_confirmed' => true, 'item_count' => $totalItems, 'actor_type' => $actorType], JSON_THROW_ON_ERROR),
                'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $lockedQuote->load('items');
        });
    }
}
