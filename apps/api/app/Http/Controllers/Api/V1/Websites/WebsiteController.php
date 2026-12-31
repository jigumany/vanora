<?php

namespace App\Http\Controllers\Api\V1\Websites;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Websites\Actions\ValidateProductionWebsitePublication;
use App\Domains\Websites\ResolvePublicWebsiteHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class WebsiteController
{
    public function publicResolve(Request $request): JsonResponse
    {
        abort_if(app()->environment('production') && ! config('websites.production_publication_enabled'), 404);
        $hostname = $this->normaliseHost((string) $request->query('hostname', ''));
        abort_if($hostname === '', 404);
        $preview = config('websites.preview_hosts', []);
        if (! app()->environment('production') && is_array($preview) && isset($preview[$hostname])) {
            abort_unless(str_ends_with($hostname, '.localhost'), 404);
            $organisation = DB::table('organisations')->where('public_id', $preview[$hostname])->where('status', 'active')->first();
            abort_if($organisation === null, 404);
            $site = DB::table('organisation_website_settings')->where('organisation_id', $organisation->id)->first();
            abort_if($site === null, 404);

            return response()->json(['data' => $this->present($organisation, $site, $hostname, true)])->header('Cache-Control', 'private, no-store');
        }
        $result = Cache::remember('public-website:'.$hostname, now()->addMinutes(2), function () use ($hostname): ?array {
            $domain = DB::table('organisation_website_domains')->where('hostname', $hostname)->where('is_active', true)->whereNotNull('verified_at')->first();
            if ($domain === null) {
                return null;
            }
            $organisation = DB::table('organisations')->where('id', $domain->organisation_id)->where('status', 'active')->where('verification_status', 'approved')->first();
            $site = DB::table('organisation_website_settings')->where('organisation_id', $domain->organisation_id)->where('status', 'published')->first();
            if ($organisation === null || $site === null) {
                return null;
            }

            return $this->present($organisation, $site, $hostname, false);
        });
        if ($result === null) {
            $platformHost = app(ResolvePublicWebsiteHost::class)->platformSubdomain($hostname);
            if ($platformHost !== null) {
                $organisation = DB::table('organisations')->where('id', $platformHost->organisation_id)->first();
                $site = DB::table('organisation_website_settings')->where('organisation_id', $platformHost->organisation_id)->where('status', 'published')->first();
                if ($organisation !== null && $site !== null) {
                    $result = $this->present($organisation, $site, $hostname, false);
                }
            }
        }
        abort_if($result === null, 404, 'No published website is configured for this hostname.');

        return response()->json(['data' => $result])->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=30');
    }

    public function authorizeTls(Request $request): Response
    {
        $hostname = $this->normaliseHost((string) $request->query('domain', ''));
        abort_if($hostname === '' || filter_var($hostname, FILTER_VALIDATE_IP) !== false, 404);
        $allowed = DB::table('organisation_website_domains as d')
            ->join('organisations as o', 'o.id', '=', 'd.organisation_id')
            ->join('organisation_website_settings as s', 's.organisation_id', '=', 'o.id')
            ->where('d.hostname', $hostname)->where('d.is_active', true)->whereNotNull('d.verified_at')
            ->where('o.status', 'active')->where('o.verification_status', 'approved')->where('s.status', 'published')->exists();
        $allowed = $allowed || app(ResolvePublicWebsiteHost::class)->platformSubdomain($hostname) !== null;
        abort_unless($allowed, 404);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, OperationalPermissions $permissions, string $organisation): JsonResponse
    {
        $context = $this->context($request);
        $this->authorise($permissions, $context, 'organisation.website.view');
        $settings = DB::table('organisation_website_settings')->where('organisation_id', $context->organisation->getKey())->first();
        if ($settings !== null) {
            foreach (['opening_hours', 'social_links'] as $jsonField) {
                $settings->{$jsonField} = $settings->{$jsonField} ? json_decode($settings->{$jsonField}, true) : null;
            }
        }

        return response()->json(['data' => [
            'settings' => $settings,
            'domains' => DB::table('organisation_website_domains')->where('organisation_id', $context->organisation->getKey())->orderBy('hostname')->get(['hostname', 'verified_at', 'is_active', 'is_primary', 'created_at']),
            'reviews' => DB::table('organisation_website_reviews')->where('organisation_id', $context->organisation->getKey())->orderByDesc('created_at')->get(['public_id as id', 'author_label', 'body', 'source_label', 'status', 'created_at']),
            'media' => DB::table('organisation_website_media')->where('organisation_id', $context->organisation->getKey())->orderByDesc('created_at')
                ->get(['public_id as id', 'kind', 'title', 'alt_text', 'mime_type', 'width_px', 'height_px', 'size_bytes', 'status', 'scanner_status', 'created_at']),
        ]]);
    }

    public function update(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, ValidateProductionWebsitePublication $publication, string $organisation): JsonResponse
    {
        $context = $this->context($request);
        $this->authorise($permissions, $context, 'organisation.website.update');
        $data = $request->validate([
            'brand_name' => ['sometimes', 'nullable', 'string', 'max:160'], 'service_area_label' => ['sometimes', 'nullable', 'string', 'max:160'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:180'], 'headline' => ['sometimes', 'nullable', 'string', 'max:180'],
            'supporting_text' => ['sometimes', 'nullable', 'string', 'max:500'],
            'brand_palette' => ['sometimes', 'in:mva_blue_lime,forest_sun,berry_ice,royal_sky'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:320'], 'contact_email' => ['sometimes', 'nullable', 'email', 'max:254'],
            'contact_phone' => ['sometimes', 'nullable', 'regex:/^(?=.*[1-9])\+?[0-9][0-9\s().-]{6,24}$/'], 'whatsapp_phone' => ['sometimes', 'nullable', 'regex:/^(?=.*[1-9])\+?[0-9][0-9\s().-]{6,24}$/'],
            'business_address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'google_business_profile_url' => ['sometimes', 'nullable', 'url:https', 'max:2048'],
            'opening_hours' => ['sometimes', 'nullable', 'array', 'max:14'],
            'opening_hours.*' => ['required', 'string', 'max:120'],
            'social_links' => ['sometimes', 'nullable', 'array', 'max:8'],
            'social_links.*' => ['required', 'url:https', 'max:2048'],
            'about_content' => ['sometimes', 'nullable', 'string', 'max:10000'], 'privacy_content' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'terms_content' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'cancellation_content' => ['sometimes', 'nullable', 'string', 'max:20000'], 'status' => ['sometimes', 'in:draft,published'],
            'reviews' => ['sometimes', 'array', 'max:30'], 'reviews.*' => ['array:id,author_label,body,source_label,status'],
            'reviews.*.id' => ['nullable', 'string', 'size:26'], 'reviews.*.author_label' => ['required', 'string', 'max:100'],
            'reviews.*.body' => ['required', 'string', 'max:2000'], 'reviews.*.source_label' => ['required', 'string', 'max:80'],
            'reviews.*.status' => ['required', 'in:draft,published'],
            'publish_confirmed_reviews' => ['sometimes', 'boolean'],
        ]);
        foreach (['opening_hours', 'social_links'] as $jsonField) {
            if (is_array($data[$jsonField] ?? null)) {
                $data[$jsonField] = json_encode($data[$jsonField], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
        abort_if(($data['publish_confirmed_reviews'] ?? false) && app()->environment('production') && ! config('websites.production_review_publication_enabled'), 503,
            'Review publication is locked until verified-source and consent controls are accepted.');
        abort_if(($data['status'] ?? null) === 'published' && app()->environment('production') && ! config('websites.production_publication_enabled'), 503,
            'Public website publication is locked until the production security acceptance gates are approved.');
        $before = (array) DB::table('organisation_website_settings')->where('organisation_id', $context->organisation->getKey())->first();
        $candidateSettings = array_merge($before, $data);
        if (($candidateSettings['status'] ?? null) === 'published' && app()->environment('production')) {
            $publication->handle($context->organisation->getKey(), $candidateSettings);
        }
        $reviews = $data['reviews'] ?? null;
        $publishConfirmedReviews = $data['publish_confirmed_reviews'] ?? false;
        unset($data['reviews'], $data['publish_confirmed_reviews']);
        if (is_array($reviews)) {
            foreach ($reviews as $review) {
                if (($review['status'] ?? null) === 'published' && app()->environment('production')
                    && (! $publishConfirmedReviews || ! config('websites.production_review_publication_enabled'))) {
                    throw ValidationException::withMessages(['reviews' => 'Review publication is disabled in production until verified review-source integration is approved.']);
                }
                if (isset($review['id'])) {
                    $existing = DB::table('organisation_website_reviews')->where('organisation_id', $context->organisation->getKey())->where('public_id', $review['id'])->first();
                    abort_unless($existing !== null, 404);
                    if ($existing->status === 'published' && ($review['status'] ?? null) === 'published'
                        && ($existing->author_label !== $review['author_label'] || $existing->body !== $review['body'] || $existing->source_label !== $review['source_label'])) {
                        throw ValidationException::withMessages(['reviews' => 'Published feedback is immutable. Create a new draft if corrected content is needed.']);
                    }
                }
            }
        }
        $fields = $data + ['updated_at' => now()];
        $fields['updated_at'] = now();
        DB::table('organisation_website_settings')->updateOrInsert(['organisation_id' => $context->organisation->getKey()], $fields + ['created_at' => now()]);
        $after = (array) DB::table('organisation_website_settings')->where('organisation_id', $context->organisation->getKey())->first();
        if (is_array($reviews)) {
            foreach ($reviews as $review) {
                if (isset($review['id'])) {
                    $query = DB::table('organisation_website_reviews')->where('organisation_id', $context->organisation->getKey())->where('public_id', $review['id']);
                    $query->update(['author_label' => $review['author_label'], 'body' => $review['body'], 'source_label' => $review['source_label'], 'status' => $review['status'], 'updated_at' => now()]);
                } else {
                    $reviewId = (string) Str::ulid();
                    DB::table('organisation_website_reviews')->insert(['public_id' => $reviewId, 'organisation_id' => $context->organisation->getKey(),
                        'author_label' => $review['author_label'], 'body' => $review['body'], 'source_label' => $review['source_label'], 'status' => $review['status'],
                        'created_by_user_id' => $context->user->getKey(), 'created_at' => now(), 'updated_at' => now()]);
                    $review['id'] = $reviewId;
                }
            }
            $after['reviews'] = DB::table('organisation_website_reviews')->where('organisation_id', $context->organisation->getKey())->orderByDesc('created_at')
                ->get(['public_id as id', 'author_label', 'body', 'source_label', 'status', 'created_at']);
        }
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation.website.updated', 'website', (string) $context->organisation->public_id, $before ?: null, $after, $request->attributes->get('request_id'));
        $this->clearOrganisationCache($context->organisation->getKey());

        return response()->json(['data' => $after]);
    }

    public function addDomain(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation): JsonResponse
    {
        $context = $this->context($request);
        $this->authorise($permissions, $context, 'organisation.website.update');
        $data = $request->validate(['hostname' => ['required', 'string', 'max:253']]);
        $hostname = $this->normaliseHost($data['hostname']);
        if ($hostname === '' || filter_var($hostname, FILTER_VALIDATE_IP) || ! str_contains($hostname, '.') || preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $hostname) !== 1) {
            throw ValidationException::withMessages(['hostname' => 'Enter a valid public DNS hostname without a scheme or path.']);
        }
        if (DB::table('organisation_website_domains')->where('hostname', $hostname)->exists()) {
            throw ValidationException::withMessages(['hostname' => 'This hostname is already registered.']);
        }
        $hold = DB::table('website_domain_release_holds')->where('hostname', $hostname)->first();
        if ($hold !== null && now()->lessThan($hold->released_at)) {
            throw ValidationException::withMessages(['hostname' => 'This hostname is reserved after release and cannot be reassigned yet.']);
        }
        DB::table('website_domain_release_holds')->where('hostname', $hostname)->delete();
        $token = Str::random(48);
        $id = DB::table('organisation_website_domains')->insertGetId([
            'hostname' => $hostname, 'organisation_id' => $context->organisation->getKey(), 'verification_token_hash' => hash('sha256', $token),
            'verified_at' => null, 'is_active' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation.website-domain.created', 'website_domain', (string) $id, null, ['hostname' => $hostname, 'verified' => false], $request->attributes->get('request_id'));

        return response()->json(['data' => ['hostname' => $hostname, 'verified' => false, 'verification' => ['type' => 'TXT', 'name' => '_vanora-verification.'.$hostname, 'value' => $token]]], 201);
    }

    public function verifyDomain(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $hostname): JsonResponse
    {
        $context = $this->context($request);
        $this->authorise($permissions, $context, 'organisation.website.update');
        $hostname = $this->normaliseHost($hostname);
        $domain = DB::table('organisation_website_domains')->where('organisation_id', $context->organisation->getKey())->where('hostname', $hostname)->first() ?? abort(404);
        $records = @dns_get_record('_vanora-verification.'.$hostname, DNS_TXT);
        $matches = collect(is_array($records) ? $records : [])->contains(fn (array $record): bool => hash_equals($domain->verification_token_hash, hash('sha256', (string) ($record['txt'] ?? ''))));
        if (! $matches) {
            throw ValidationException::withMessages(['hostname' => 'The required TXT verification record was not found.']);
        }
        DB::transaction(function () use ($domain): void {
            DB::table('organisations')->where('id', $domain->organisation_id)->lockForUpdate()->first();
            DB::table('organisation_website_domains')->where('id', $domain->id)->lockForUpdate()->first();
            $hasPrimary = DB::table('organisation_website_domains')->where('organisation_id', $domain->organisation_id)->where('is_primary', true)->exists();
            DB::table('organisation_website_domains')->where('id', $domain->id)->update(['verified_at' => now(), 'is_active' => true, 'is_primary' => ! $hasPrimary, 'updated_at' => now()]);
        });
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation.website-domain.verified', 'website_domain', $hostname, ['verified' => false], ['verified' => true], $request->attributes->get('request_id'));
        $this->clearOrganisationCache((int) $domain->organisation_id);

        return response()->json(['data' => ['hostname' => $hostname, 'verified' => true, 'active' => true]]);
    }

    public function setPrimaryDomain(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $hostname): JsonResponse
    {
        $context = $this->context($request);
        $this->authorise($permissions, $context, 'organisation.website.update');
        $hostname = $this->normaliseHost($hostname);
        $domain = DB::table('organisation_website_domains')->where('organisation_id', $context->organisation->getKey())
            ->where('hostname', $hostname)->where('is_active', true)->whereNotNull('verified_at')->first() ?? abort(404);
        DB::transaction(function () use ($context, $domain): void {
            DB::table('organisations')->where('id', $context->organisation->getKey())->lockForUpdate()->first();
            DB::table('organisation_website_domains')->where('organisation_id', $context->organisation->getKey())->update(['is_primary' => false, 'updated_at' => now()]);
            DB::table('organisation_website_domains')->where('id', $domain->id)->update(['is_primary' => true, 'updated_at' => now()]);
        });
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation.website-domain.primary-selected', 'website_domain', $hostname,
            null, ['hostname' => $hostname], $request->attributes->get('request_id'));
        $this->clearOrganisationCache($context->organisation->getKey());

        return response()->json(['data' => ['hostname' => $hostname, 'is_primary' => true]]);
    }

    public function deleteDomain(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $hostname): Response
    {
        $context = $this->context($request);
        $this->authorise($permissions, $context, 'organisation.website.update');
        $hostname = $this->normaliseHost($hostname);
        $domain = DB::table('organisation_website_domains')->where('organisation_id', $context->organisation->getKey())->where('hostname', $hostname)->first() ?? abort(404);
        DB::transaction(function () use ($domain, $hostname): void {
            DB::table('organisations')->where('id', $domain->organisation_id)->lockForUpdate()->first();
            DB::table('organisation_website_domains')->where('id', $domain->id)->delete();
            DB::table('website_domain_release_holds')->updateOrInsert(['hostname' => $hostname], ['released_at' => now()->addDays(7)]);
            if ($domain->is_primary) {
                $next = DB::table('organisation_website_domains')->where('organisation_id', $domain->organisation_id)
                    ->where('is_active', true)->whereNotNull('verified_at')->orderBy('created_at')->value('id');
                if ($next !== null) {
                    DB::table('organisation_website_domains')->where('id', $next)->update(['is_primary' => true, 'updated_at' => now()]);
                }
            }
        });
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation.website-domain.removed', 'website_domain', $hostname, ['hostname' => $hostname], null, $request->attributes->get('request_id'));
        $this->clearOrganisationCache((int) $domain->organisation_id);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function present(object $organisation, object $site, string $hostname, bool $preview): array
    {
        $services = DB::table('organisation_services')->join('transport_services', 'transport_services.id', '=', 'organisation_services.transport_service_id')
            ->where('organisation_services.organisation_id', $organisation->id)->where('organisation_services.is_enabled', true)
            ->where('organisation_services.website_visible', true)->where('transport_services.is_active', true)
            ->orderBy('organisation_services.website_display_order')->orderBy('transport_services.name')
            ->get(['transport_services.public_id as id', 'transport_services.name', 'organisation_services.website_title as title',
                'organisation_services.public_description as description', 'organisation_services.website_display_order as display_order'])->all();
        $areas = DB::table('service_areas')->where('organisation_id', $organisation->id)->where('is_active', true)
            ->orderBy('name')->limit(20)->get(['name', 'purpose'])->all();
        $reviews = DB::table('organisation_website_reviews')->where('organisation_id', $organisation->id)->where('status', 'published')
            ->orderByDesc('created_at')->limit(10)->get(['author_label as name', 'body as text', 'source_label', 'status'])->all();
        $media = DB::table('organisation_website_media')->where('organisation_id', $organisation->id)->where('status', 'approved')
            ->where('scanner_status', 'clean')->orderByDesc('created_at')
            ->get(['public_id as id', 'kind', 'title', 'alt_text', 'width_px', 'height_px'])
            ->map(fn (object $row): array => (array) $row + ['url' => '/api/v1/public/websites/'.rawurlencode($hostname).'/media/'.rawurlencode($row->id)])->values()->all();
        $visibleVehicleTypeIds = DB::table('vehicles')->where('organisation_id', $organisation->id)->where('status', 'active')
            ->where('website_visible', true)->where('capacity_verified', true)->distinct()->pluck('vehicle_type_id');
        $fleet = DB::table('vehicle_types as vt')->join('organisation_service_vehicle_types as osv', 'osv.vehicle_type_id', '=', 'vt.id')
            ->join('organisation_services as os', 'os.id', '=', 'osv.organisation_service_id')
            ->join('transport_services as ts', 'ts.id', '=', 'os.transport_service_id')
            ->whereIn('vt.id', $visibleVehicleTypeIds)->where('vt.is_active', true)->where('os.organisation_id', $organisation->id)
            ->where('os.is_enabled', true)->where('os.website_visible', true)->where('ts.is_active', true)
            ->orderBy('osv.website_display_order')->orderBy('vt.display_order')->orderBy('vt.name')->orderBy('os.website_display_order')
            ->get(['vt.public_id as id', 'vt.name as catalogue_name', 'osv.website_title as title', 'osv.website_capacity_label as capacity_label',
                'osv.website_description as description', 'osv.website_equipment as equipment'])
            ->unique('id')->values()->map(function (object $row): array {
                $equipment = is_string($row->equipment) ? json_decode($row->equipment, true) : null;

                return ['id' => $row->id, 'name' => $row->title ?: $row->catalogue_name,
                    'capacity_label' => $row->capacity_label, 'description' => $row->description
                        ?: 'The provider will check this vehicle category against your confirmed items and access requirements.',
                    'equipment' => is_array($equipment) ? array_values(array_filter($equipment, 'is_string')) : []];
            })->all();

        // An empty service-to-vehicle mapping means every active vehicle type
        // is eligible for that service in RecommendVehicles. Keep the public
        // fleet consistent with that rule instead of hiding verified vehicles.
        $hasExplicitVehicleMappings = DB::table('organisation_service_vehicle_types as osv')
            ->join('organisation_services as os', 'os.id', '=', 'osv.organisation_service_id')
            ->where('os.organisation_id', $organisation->id)->exists();
        if ($fleet === [] && ! $hasExplicitVehicleMappings && $visibleVehicleTypeIds->isNotEmpty()) {
            $fleet = DB::table('vehicle_types as vt')->join('vehicles as v', 'v.vehicle_type_id', '=', 'vt.id')
                ->whereIn('vt.id', $visibleVehicleTypeIds)->where('vt.is_active', true)
                ->where('v.organisation_id', $organisation->id)->where('v.status', 'active')
                ->where('v.website_visible', true)->where('v.capacity_verified', true)
                ->orderBy('vt.display_order')->orderBy('vt.name')->orderBy('v.public_id')
                ->get(['vt.public_id as id', 'vt.name', 'vt.display_order', 'v.public_id as vehicle_id',
                    'v.internal_length_mm', 'v.internal_width_mm', 'v.internal_height_mm', 'v.usable_payload_grams'])
                ->groupBy('id')->map(static fn ($vehicles) => $vehicles->sortBy(static fn (object $vehicle): int => (int) $vehicle->internal_length_mm * (int) $vehicle->internal_width_mm * (int) $vehicle->internal_height_mm)->first())
                ->sortBy([['display_order', 'asc'], ['name', 'asc']])
                ->values()
                ->map(static function (object $vehicle): array {
                    $loadSpace = implode(' × ', array_map(static fn (int $millimetres): string => number_format($millimetres / 1000, 2, '.', ''), [
                        (int) $vehicle->internal_length_mm, (int) $vehicle->internal_width_mm, (int) $vehicle->internal_height_mm,
                    ])).' m';

                    return ['id' => $vehicle->id, 'name' => $vehicle->name,
                        'capacity_label' => 'Verified example load space '.$loadSpace.' · payload up to '.number_format(((int) $vehicle->usable_payload_grams) / 1000, 0, '.', ',').' kg',
                        'description' => 'Vehicle suitability and availability are checked against your move before a booking is confirmed.',
                        'equipment' => []];
                })->all();
        }

        $primaryHostname = DB::table('organisation_website_domains')->where('organisation_id', $organisation->id)
            ->where('is_active', true)->whereNotNull('verified_at')->where('is_primary', true)->value('hostname') ?: $hostname;

        return ['hostname' => $hostname, 'primary_hostname' => $primaryHostname, 'preview' => $preview, 'organisation_id' => $organisation->public_id, 'name' => $site->brand_name ?: $organisation->name,
            'service_area_label' => $site->service_area_label, 'tagline' => $site->tagline, 'headline' => $site->headline, 'supporting_text' => $site->supporting_text,
            'brand_palette' => $site->brand_palette ?: 'mva_blue_lime', 'meta_description' => $site->meta_description, 'contact_email' => $site->contact_email ?: $organisation->contact_email,
            'contact_phone' => $site->contact_phone ?: $organisation->contact_phone, 'whatsapp_phone' => $site->whatsapp_phone,
            'business_address' => $site->business_address, 'opening_hours' => $site->opening_hours ? json_decode($site->opening_hours, true) : null,
            'social_links' => $site->social_links ? json_decode($site->social_links, true) : null,
            'google_business_profile_url' => $site->google_business_profile_url,
            'about_content' => $site->about_content, 'privacy_content' => $site->privacy_content, 'terms_content' => $site->terms_content,
            'cancellation_content' => $site->cancellation_content,
            'services' => $services, 'areas' => $areas, 'fleet' => $fleet, 'media' => $media, 'reviews' => $reviews];
    }

    private function normaliseHost(string $hostname): string
    {
        $hostname = strtolower(rtrim(trim($hostname), '.'));
        $hostname = preg_replace('/:\d+$/', '', $hostname) ?? '';
        if (function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($hostname, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $hostname = is_string($ascii) ? $ascii : '';
        }

        return $hostname;
    }

    private function clearOrganisationCache(int $organisationId): void
    {
        DB::table('organisation_website_domains')->where('organisation_id', $organisationId)->pluck('hostname')->each(fn (string $hostname) => Cache::forget('public-website:'.$hostname));
    }

    private function context(Request $request): TenantContext
    {
        return $request->attributes->get(TenantContext::class);
    }

    private function authorise(OperationalPermissions $permissions, TenantContext $context, string $permission): void
    {
        abort_unless($permissions->organisation($context->user, $context, $permission), 403);
    }
}
