<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Quotations\Actions\CalculatePublicQuoteEstimate;
use App\Domains\Websites\ResolvePublicWebsiteHost;
use App\Mail\QuoteRequestVerificationMail;
use App\Models\InventoryItem;
use App\Models\InventoryVariant;
use App\Models\Organisation;
use App\Models\OrganisationService;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class QuoteRequestController
{
    public function store(Request $request, string $organisation, OperationalPermissions $permissions): JsonResponse
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($context instanceof TenantContext, 404);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.quote-requests.manage'), 403);
        $request->request->remove('provider_organisation_id');

        return $this->create($request, $context->organisation);
    }

    public function createGuest(Request $request): JsonResponse
    {
        $providerId = $request->validate(['provider_organisation_id' => ['required', 'string', 'size:26']])['provider_organisation_id'];
        $providerQuery = Organisation::query()->where('public_id', $providerId)->where('status', 'active');
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            $providerQuery->where('verification_status', 'approved');
        }
        $provider = $providerQuery->firstOrFail();
        $request->request->remove('provider_organisation_id');
        $request->merge(['channel' => 'direct']);

        return $this->create($request, $provider);
    }

    public function createFromWebsite(Request $request, string $hostname, ResolvePublicWebsiteHost $hosts, CalculatePublicQuoteEstimate $estimate): JsonResponse
    {
        $domain = $hosts->handle($hostname);
        $provider = Organisation::query()->whereKey($domain->organisation_id)->where('status', 'active')->firstOrFail();
        $request->request->remove('provider_organisation_id');
        $request->merge(['channel' => 'direct']);

        // Website requests remain guest-owned even when the browser has an
        // unrelated session. Linking to an account is a verified follow-up.
        return $this->create($request, $provider, guestOnly: true, publicWebsite: true, estimateCalculator: $estimate);
    }

    private function create(Request $request, Organisation $provider, bool $guestOnly = false, bool $publicWebsite = false,
        ?CalculatePublicQuoteEstimate $estimateCalculator = null): JsonResponse
    {
        $data = $request->validate([
            'contact_name' => ['required', 'string', 'max:160'], 'contact_email' => ['required', 'email', 'max:254'],
            'contact_phone' => ['nullable', 'string', 'max:40'], 'channel' => ['required', 'in:direct,company_assisted,platform,external'],
            'transport_service_id' => ['required', 'string', 'size:26'], 'journey' => ['required', 'array:collection,delivery'],
            'journey.collection' => ['required', 'array:postcode,address_line_1,longitude,latitude'], 'journey.delivery' => ['required', 'array:postcode,address_line_1,longitude,latitude'],
            'journey.collection.postcode' => ['required', 'string', 'max:16'], 'journey.delivery.postcode' => ['required', 'string', 'max:16'],
            'journey.collection.longitude' => ['nullable', 'numeric', 'between:-180,180'], 'journey.collection.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'journey.delivery.longitude' => ['nullable', 'numeric', 'between:-180,180'], 'journey.delivery.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'journey.collection.address_line_1' => ['sometimes', 'nullable', 'string', 'max:180'], 'journey.delivery.address_line_1' => ['sometimes', 'nullable', 'string', 'max:180'],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'], 'preferred_time_window' => ['nullable', 'string', 'max:80'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'collection_access' => ['required', 'array:property_type,floor_level,stairs,lift_available,lift_suitable,parking_available,walking_distance_metres,unknown,difficult_access,customer_loading_assistance'],
            'delivery_access' => ['required', 'array:property_type,floor_level,stairs,lift_available,lift_suitable,parking_available,walking_distance_metres,unknown,difficult_access,customer_loading_assistance'],
            'collection_access.property_type' => ['required', 'in:house,flat,office,storage,other'], 'delivery_access.property_type' => ['required', 'in:house,flat,office,storage,other'],
            'collection_access.floor_level' => ['nullable', 'integer', 'between:-10,200'], 'delivery_access.floor_level' => ['nullable', 'integer', 'between:-10,200'],
            'collection_access.stairs' => ['required', 'boolean'], 'delivery_access.stairs' => ['required', 'boolean'],
            'collection_access.lift_available' => ['required', 'boolean'], 'delivery_access.lift_available' => ['required', 'boolean'],
            'collection_access.lift_suitable' => ['nullable', 'boolean'], 'delivery_access.lift_suitable' => ['nullable', 'boolean'],
            'collection_access.parking_available' => ['required', 'boolean'], 'delivery_access.parking_available' => ['required', 'boolean'],
            'collection_access.walking_distance_metres' => ['required', 'integer', 'min:0', 'max:100000'], 'delivery_access.walking_distance_metres' => ['required', 'integer', 'min:0', 'max:100000'],
            'collection_access.unknown' => ['sometimes', 'boolean'], 'delivery_access.unknown' => ['sometimes', 'boolean'],
            'collection_access.difficult_access' => ['sometimes', 'boolean'], 'delivery_access.difficult_access' => ['sometimes', 'boolean'],
            'collection_access.customer_loading_assistance' => ['sometimes', 'boolean'], 'delivery_access.customer_loading_assistance' => ['sometimes', 'boolean'],
            'items' => ['sometimes', 'array', 'max:200'],
            'items.*' => ['array:item_id,variant_id,source,name,quantity,length_mm,width_mm,height_mm,weight_grams,fragile,requires_disassembly,stackable,restricted_goods,prohibited_goods,contains_prohibited_goods,measurement_source,handling_requirements,inventory_item_id,inventory_variant_id,manual_review_required'],
            'items.*.item_id' => ['nullable', 'string', 'size:26'],
            'items.*.variant_id' => ['nullable', 'string', 'size:26'], 'items.*.source' => ['required', 'in:standard,customer,operator'],
            'items.*.name' => ['required', 'string', 'max:180'], 'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.length_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'items.*.width_mm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'items.*.height_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'items.*.weight_grams' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'items.*.fragile' => ['sometimes', 'boolean'], 'items.*.requires_disassembly' => ['sometimes', 'boolean'],
            'items.*.stackable' => ['sometimes', 'nullable', 'boolean'], 'items.*.restricted_goods' => ['sometimes', 'boolean'],
            'items.*.prohibited_goods' => ['prohibited'], 'items.*.contains_prohibited_goods' => ['sometimes', 'boolean'],
            'items.*.measurement_source' => ['sometimes', 'in:catalogue_estimate,customer_reported'],
            'items.*.inventory_item_id' => ['prohibited'], 'items.*.inventory_variant_id' => ['prohibited'],
            'items.*.manual_review_required' => ['prohibited'],
            'items.*.handling_requirements' => ['sometimes', 'array', 'max:30'], 'items.*.handling_requirements.*' => ['string', 'max:80'],
            'customer_user_id' => ['prohibited'], 'guest_credential_hash' => ['prohibited'],
            'contact_verified_at' => ['prohibited'], 'inventory_confirmed' => ['prohibited'], 'status' => ['prohibited'],
            'guest_access_credential' => ['prohibited'], 'contact_verification_code' => ['prohibited'],
        ]);
        $this->assertOnlyAllowedKeys($request, [
            'contact_name', 'contact_email', 'contact_phone', 'channel', 'transport_service_id', 'journey',
            'preferred_date', 'preferred_time_window', 'instructions', 'collection_access', 'delivery_access', 'items',
        ], '');
        $data['items'] ??= [];
        foreach (['collection', 'delivery'] as $point) {
            $this->assertOnlyAllowedKeys($request, ['postcode', 'address_line_1', 'longitude', 'latitude'], "journey.$point");
        }
        $this->assertOnlyAllowedKeys($request, ['collection', 'delivery'], 'journey');
        $this->assertOnlyAllowedKeys($request, ['property_type', 'floor_level', 'stairs', 'lift_available', 'lift_suitable',
            'parking_available', 'walking_distance_metres', 'unknown', 'difficult_access', 'customer_loading_assistance'], 'collection_access');
        $this->assertOnlyAllowedKeys($request, ['property_type', 'floor_level', 'stairs', 'lift_available', 'lift_suitable',
            'parking_available', 'walking_distance_metres', 'unknown', 'difficult_access', 'customer_loading_assistance'], 'delivery_access');
        foreach (array_keys($request->input('items', [])) as $index) {
            $this->assertOnlyAllowedKeys($request, ['item_id', 'variant_id', 'source', 'name', 'quantity', 'length_mm', 'width_mm',
                'height_mm', 'weight_grams', 'fragile', 'requires_disassembly', 'stackable', 'restricted_goods',
                'contains_prohibited_goods', 'measurement_source', 'handling_requirements'], "items.$index");
        }
        foreach (['collection', 'delivery'] as $point) {
            $longitude = $data['journey'][$point]['longitude'] ?? null;
            $latitude = $data['journey'][$point]['latitude'] ?? null;
            if ($longitude === null && $latitude === null) {
                unset($data['journey'][$point]['longitude'], $data['journey'][$point]['latitude']);
            } elseif ($longitude === null || $latitude === null) {
                throw ValidationException::withMessages(["journey.$point" => 'Provide both longitude and latitude, or omit both.']);
            }
        }
        foreach ($data['items'] as $index => $itemData) {
            if ($data['channel'] === 'direct' && ($itemData['source'] === 'operator'
                || ($itemData['measurement_source'] ?? null) === 'operator_measured')) {
                throw ValidationException::withMessages(["items.$index.measurement_source" => 'Customers cannot claim an operator or AI measurement source.']);
            }
            if ($data['channel'] === 'direct' && $itemData['source'] === 'standard'
                && (! isset($itemData['item_id']) || (isset($itemData['length_mm']) || isset($itemData['width_mm']) || isset($itemData['height_mm']) || isset($itemData['weight_grams'])))) {
                throw ValidationException::withMessages(["items.$index.source" => 'Catalogue entries must reference an active catalogue item; customer supplied measurements use customer source.']);
            }
            if ($data['channel'] === 'direct' && isset($itemData['measurement_source'])
                && $itemData['measurement_source'] !== (($itemData['source'] ?? '') === 'standard' ? 'catalogue_estimate' : 'customer_reported')) {
                throw ValidationException::withMessages(["items.$index.measurement_source" => 'Customers cannot choose a measurement provenance inconsistent with their entry.']);
            }
            if ($data['channel'] === 'direct' && ($itemData['contains_prohibited_goods'] ?? false)) {
                throw ValidationException::withMessages(["items.$index.contains_prohibited_goods" => 'This goods category cannot be transported through Vanora.']);
            }
        }
        $service = OrganisationService::query()->where('organisation_id', $provider->getKey())->where('is_enabled', true)
            ->where('website_visible', true)
            ->whereHas('transportService', fn ($query) => $query->where('public_id', $data['transport_service_id'])->where('is_active', true))->firstOrFail();
        $customer = $guestOnly ? null : $request->user();
        if ($data['channel'] === 'direct' && $customer !== null
            && (! $customer->hasVerifiedEmail() || mb_strtolower($customer->email) !== mb_strtolower($data['contact_email']))) {
            throw ValidationException::withMessages(['contact_email' => 'A signed-in direct customer must use the same verified account email. Provider-assisted requests use the company-assisted channel.']);
        }
        $customerId = $data['channel'] === 'direct' && $customer !== null ? $customer->getKey() : null;
        $contactVerifiedAt = $customerId === null ? null : now();
        $credential = $contactVerifiedAt ? null : Str::random(64);
        // Public website guests authenticate quote and photo access with their
        // high-entropy request credential. Verify their email only when
        // they try to create a booking; do not add a verification step to the
        // quote request journey.
        $verificationCode = $contactVerifiedAt || $data['channel'] === 'direct' ? null : (string) random_int(100000, 999999);

        // Recalculate a preliminary price from server-owned catalogue and pricing data.
        // Mixed/custom/photo-only inventories stay eligible for a request, but do not
        // receive a possibly misleading partial estimate.
        $preliminaryEstimate = null;
        $catalogueOnly = $data['items'] !== [] && collect($data['items'])->every(static fn (array $item): bool => $item['source'] === 'standard' && isset($item['item_id'])
            && array_intersect(['length_mm', 'width_mm', 'height_mm', 'weight_grams'], array_keys($item)) === []
            && ! ($item['restricted_goods'] ?? false) && ! ($item['contains_prohibited_goods'] ?? false));
        if ($publicWebsite && $estimateCalculator !== null && $catalogueOnly) {
            try {
                $estimateResult = $estimateCalculator->handle((int) $provider->getKey(), $service->transportService->public_id,
                    $data['journey']['collection']['postcode'], $data['journey']['delivery']['postcode'],
                    array_map(static fn (array $item): array => array_filter([
                        'item_id' => $item['item_id'], 'variant_id' => $item['variant_id'] ?? null, 'quantity' => $item['quantity'],
                    ], static fn (mixed $value): bool => $value !== null), $data['items']), $data['preferred_date'] ?? null);
                if (($estimateResult['available'] ?? false) === true) {
                    $preliminaryEstimate = [
                        'currency' => $estimateResult['currency'], 'total_minor' => $estimateResult['total_minor'],
                        'line_items' => $estimateResult['line_items'], 'assumptions' => $estimateResult['assumptions'] ?? [],
                    ];
                }
            } catch (\Throwable) {
                // Pricing integrations are advisory during request submission. A failure
                // must not discard a valid customer lead.
            }
        }

        $quote = DB::transaction(function () use ($data, $provider, $service, $customerId, $contactVerifiedAt, $credential, $verificationCode, $request, $publicWebsite, $preliminaryEstimate): QuoteRequest {
            $quote = QuoteRequest::query()->create([
                'provider_organisation_id' => $provider->getKey(), 'customer_user_id' => $customerId,
                'contact_name' => $data['contact_name'], 'contact_email' => $data['contact_email'], 'contact_phone' => $data['contact_phone'] ?? null,
                'channel' => $data['channel'], 'transport_service_id' => $service->transport_service_id,
                'journey' => $data['journey'], 'preferred_date' => $data['preferred_date'] ?? null,
                'preferred_time_window' => $data['preferred_time_window'] ?? null, 'instructions' => $data['instructions'] ?? null,
                'collection_access' => $data['collection_access'], 'delivery_access' => $data['delivery_access'],
                'status' => 'submitted', 'inventory_confirmed' => false,
                'guest_credential_hash' => $credential === null ? null : hash('sha256', $credential),
                'guest_expires_at' => $credential === null ? null : now()->addDays(14), 'contact_verified_at' => $contactVerifiedAt,
                'contact_verification_code_hash' => $verificationCode === null ? null : hash('sha256', $verificationCode),
                'contact_verification_expires_at' => $verificationCode === null ? null : now()->addMinutes(30),
            ]);
            foreach ($data['items'] as $loopIndex => $itemData) {
                $variant = isset($itemData['variant_id']) ? InventoryVariant::query()->where('public_id', $itemData['variant_id'])->where('is_active', true)
                    ->whereHas('item', fn ($query) => $query->where('is_active', true)->whereHas('category', fn ($category) => $category->where('is_active', true)))->first() : null;
                $item = isset($itemData['item_id']) ? InventoryItem::query()->where('public_id', $itemData['item_id'])->where('is_active', true)
                    ->whereHas('category', fn ($category) => $category->where('is_active', true))->first() : null;
                if (isset($itemData['item_id']) && $item === null) {
                    abort(422, 'Unavailable catalogue item.');
                }
                if ($variant !== null && $item === null) {
                    $item = $variant->item()->where('is_active', true)->first();
                }
                if ($variant !== null && ($item === null || $variant->inventory_item_id !== $item->getKey())) {
                    abort(422, 'Unavailable catalogue variant.');
                }
                if (isset($itemData['variant_id']) && $variant === null) {
                    abort(422, 'Unavailable catalogue variant.');
                }
                if ($item?->prohibited_goods) {
                    throw ValidationException::withMessages(["items.{$loopIndex}.item_id" => 'This catalogue item is prohibited.']);
                }
                $length = $itemData['length_mm'] ?? $variant->length_mm ?? $item?->length_mm;
                $width = $itemData['width_mm'] ?? $variant->width_mm ?? $item?->width_mm;
                $height = $itemData['height_mm'] ?? $variant->height_mm ?? $item?->height_mm;
                $weight = $itemData['weight_grams'] ?? $variant->weight_grams ?? $item?->weight_grams;
                $hasMeasuredOverride = isset($itemData['length_mm']) || isset($itemData['width_mm']) || isset($itemData['height_mm']) || isset($itemData['weight_grams']);
                $measurementSource = $itemData['measurement_source'] ?? ($item !== null && ! $hasMeasuredOverride
                    ? 'catalogue_estimate' : ($itemData['source'] === 'operator' ? 'operator_measured' : 'customer_reported'));
                $stackable = $itemData['stackable'] ?? $item?->stackable;
                $restrictedGoods = ($itemData['restricted_goods'] ?? false) || ($item->restricted_goods ?? false);
                $snapshot = [
                    'name' => $item->name ?? $itemData['name'], 'code' => $item->code ?? null,
                    'variant_name' => $variant->name ?? null, 'variant_code' => $variant->code ?? null,
                    'dimensions_mm' => [$length, $width, $height],
                    'weight_grams' => $weight,
                    'fragile' => $itemData['fragile'] ?? $item->fragile ?? false, 'stackable' => $stackable,
                    'measurement_source' => $measurementSource,
                    'permitted_orientations' => $item->permitted_orientations ?? [],
                    'crew_required' => $item->crew_required ?? 1,
                    'required_equipment' => $item->required_equipment ?? [],
                    'handling_requirements' => $itemData['handling_requirements'] ?? $item->handling_requirements ?? [],
                    'restricted_goods' => $restrictedGoods, 'disassembly_possible' => $item->disassembly_possible ?? false,
                ];
                $quote->items()->create([
                    'inventory_item_id' => $item?->getKey(), 'inventory_variant_id' => $variant?->getKey(), 'source' => $itemData['source'],
                    'snapshot_code' => $variant->code ?? $item?->code, 'snapshot_name' => $variant->name ?? $item->name ?? $itemData['name'],
                    'snapshot' => $snapshot, 'quantity' => $itemData['quantity'],
                    'length_mm' => $length, 'width_mm' => $width,
                    'height_mm' => $height, 'weight_grams' => $weight,
                    'weight_known' => $weight !== null,
                    'measurement_source' => $measurementSource, 'stackable' => $stackable,
                    'fragile' => $itemData['fragile'] ?? $item->fragile ?? false,
                    'requires_disassembly' => $itemData['requires_disassembly'] ?? false,
                    'handling_requirements' => $itemData['handling_requirements'] ?? $item->handling_requirements ?? [],
                    'manual_review_required' => $restrictedGoods,
                ]);
            }
            app(RecordAuditEvent::class)->handle($provider->getKey(), $request->user()?->getKey(), 'quote_request.created', 'quote_request', $quote->public_id,
                null, ['channel' => $quote->channel, 'transport_service_id' => $service->transportService->public_id, 'item_count' => count($data['items'])],
                $request->attributes->get('request_id'));

            if ($publicWebsite) {
                DB::table('outbox_events')->insert([
                    'id' => (string) Str::ulid(), 'event_type' => 'website.quote-request.created.v1',
                    'aggregate_type' => 'quote_request', 'aggregate_id' => $quote->public_id,
                    'organisation_id' => $provider->getKey(), 'payload_version' => 1,
                    'payload' => json_encode(['quote_request_id' => $quote->public_id, 'preliminary_estimate' => $preliminaryEstimate], JSON_THROW_ON_ERROR),
                    'status' => 'pending', 'available_at' => now(), 'attempts' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($credential !== null) {
                    DB::table('outbox_events')->insert([
                        'id' => (string) Str::ulid(), 'event_type' => 'website.quote-request.acknowledged.v1',
                        'aggregate_type' => 'quote_request', 'aggregate_id' => $quote->public_id,
                        'organisation_id' => $provider->getKey(), 'payload_version' => 1,
                        'payload' => json_encode([
                            'quote_request_id' => $quote->public_id,
                            'encrypted_credential' => Crypt::encryptString($credential),
                        ], JSON_THROW_ON_ERROR),
                        'status' => 'pending', 'available_at' => now(), 'attempts' => 0,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            return $quote->load('items');
        });

        // Direct guests receive their secure reopen link through the transactional outbox.
        // Email verification remains a booking-time safeguard, not a quote-request step.
        if ($verificationCode !== null) {
            try {
                Mail::to($quote->contact_email)->queue(new QuoteRequestVerificationMail($verificationCode, $credential));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
        $safe = ['id' => $quote->public_id, 'channel' => $quote->channel, 'status' => $quote->status,
            'preferred_date' => $quote->preferred_date?->toDateString(), 'inventory_confirmed' => $quote->inventory_confirmed,
            'preliminary_estimate' => $preliminaryEstimate,
            'items' => $quote->items->map(static fn ($item): array => ['id' => $item->public_id, 'name' => $item->snapshot_name, 'quantity' => $item->quantity])];
        $body = ['data' => $safe];
        if ($data['channel'] === 'direct' && $customerId === null) {
            $body['guest_access_credential'] = $credential;
        }

        return response()->json($body, 201)->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    /** @param list<string> $allowed */
    private function assertOnlyAllowedKeys(Request $request, array $allowed, string $path): void
    {
        $value = $path === '' ? $request->all() : data_get($request->all(), $path);
        if (! is_array($value)) {
            return;
        }
        $unexpected = array_diff(array_keys($value), $allowed);
        if ($unexpected !== []) {
            throw ValidationException::withMessages([$path === '' ? 'request' : $path => 'The request contains unsupported fields.']);
        }
    }
}
