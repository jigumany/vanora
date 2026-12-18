<?php

namespace App\Domains\Services\Actions;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Websites\InvalidateWebsiteCache;
use App\Models\Organisation;
use App\Models\OrganisationService;
use App\Models\TransportService;
use App\Models\VehicleType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ConfigureOrganisationService
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(TenantContext $context, array $data, ?string $publicId, ?string $correlationId): OrganisationService
    {
        $configuration = DB::transaction(function () use ($context, $data, $publicId, $correlationId): OrganisationService {
            Organisation::query()->whereKey($context->organisation->getKey())->lockForUpdate()->firstOrFail();
            $configuration = $publicId === null ? new OrganisationService : OrganisationService::query()
                ->where('organisation_id', $context->organisation->getKey())->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            Gate::forUser($context->user)->authorize($configuration->exists ? 'update' : 'create', [$configuration->exists ? $configuration : OrganisationService::class, $context]);
            $service = $configuration->exists
                ? TransportService::query()->whereKey($configuration->transport_service_id)->lockForUpdate()->firstOrFail()
                : TransportService::query()->where('public_id', $data['service_id'])->lockForUpdate()->firstOrFail();
            if (! $configuration->exists) {
                abort_if(OrganisationService::query()->where('organisation_id', $context->organisation->getKey())->where('transport_service_id', $service->getKey())->exists(), 409, 'This service is already configured.');
            }
            $enabled = $data['is_enabled'] ?? ($configuration->exists ? $configuration->is_enabled : true);
            if ($enabled && ! $service->is_active && (! $configuration->exists || ! $configuration->is_enabled)) {
                throw ValidationException::withMessages(['is_enabled' => 'An inactive platform service cannot be enabled.']);
            }
            $before = $configuration->exists ? $configuration->attributesToArray() + ['vehicle_types' => $configuration->vehicleTypes()->pluck('public_id')->all()] : null;
            $vehicleTypeCards = $data['vehicle_type_cards'] ?? null;
            unset($data['vehicle_type_cards']);
            $configuration->fill($data)->forceFill(['organisation_id' => $context->organisation->getKey(), 'transport_service_id' => $service->getKey()]);
            $notice = $configuration->minimum_notice_minutes ?? 0;
            $advance = $configuration->maximum_advance_days;
            if ($advance !== null && $notice > $advance * 1440) {
                throw ValidationException::withMessages(['maximum_advance_days' => 'The advance period must accommodate the minimum notice.']);
            }
            $configuration->save();
            if (array_key_exists('vehicle_type_ids', $data)) {
                $types = VehicleType::query()->whereIn('public_id', $data['vehicle_type_ids'])->orderBy('id')->lockForUpdate()->get();
                if ($types->count() !== count($data['vehicle_type_ids'])) {
                    throw ValidationException::withMessages(['vehicle_type_ids' => 'A vehicle type is unavailable.']);
                }
                $existing = $configuration->vehicleTypes()->pluck('vehicle_types.id')->all();
                foreach ($types as $type) {
                    if (! $type->is_active && ! in_array($type->getKey(), $existing, true)) {
                        throw ValidationException::withMessages(['vehicle_type_ids' => 'An inactive vehicle type cannot be newly associated.']);
                    }
                }
                $configuration->vehicleTypes()->sync($types->modelKeys());
            }
            if (is_array($vehicleTypeCards)) {
                $cardIds = array_column($vehicleTypeCards, 'id');
                $associatedTypes = $configuration->vehicleTypes()->whereIn('vehicle_types.public_id', $cardIds)->get()->keyBy('public_id');
                if ($associatedTypes->count() !== count($cardIds)) {
                    throw ValidationException::withMessages(['vehicle_type_cards' => 'Public vehicle details can only be configured for vehicle categories enabled for this service.']);
                }
                foreach ($vehicleTypeCards as $card) {
                    $type = $associatedTypes->get($card['id']) ?? throw ValidationException::withMessages(['vehicle_type_cards' => 'A selected public vehicle category is no longer available.']);
                    DB::table('organisation_service_vehicle_types')->where('organisation_service_id', $configuration->getKey())->where('vehicle_type_id', $type->getKey())
                        ->update(['website_title' => $card['title'] ?? null, 'website_capacity_label' => $card['capacity_label'] ?? null,
                            'website_description' => $card['description'] ?? null,
                            'website_equipment' => isset($card['equipment']) ? json_encode($card['equipment'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
                            'website_display_order' => $card['display_order'] ?? 0]);
                }
            }
            $configuration->refresh()->load(['transportService', 'vehicleTypes']);
            $websiteCards = DB::table('organisation_service_vehicle_types as osv')->join('vehicle_types as vt', 'vt.id', '=', 'osv.vehicle_type_id')
                ->where('osv.organisation_service_id', $configuration->getKey())->orderBy('osv.website_display_order')->orderBy('vt.name')
                ->get(['vt.public_id as id', 'osv.website_title as title', 'osv.website_capacity_label as capacity_label', 'osv.website_description as description', 'osv.website_equipment as equipment', 'osv.website_display_order as display_order']);
            $after = $configuration->attributesToArray() + ['vehicle_types' => $configuration->vehicleTypes->pluck('public_id')->all(), 'website_vehicle_cards' => $websiteCards];
            $this->audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation-service.configured', OrganisationService::class, $configuration->public_id, $before, $after, $correlationId);

            return $configuration;
        });
        app(InvalidateWebsiteCache::class)->handle($context->organisation->getKey());

        return $configuration;
    }
}
