<?php

namespace App\Domains\Services\Actions;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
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
        return DB::transaction(function () use ($context, $data, $publicId, $correlationId): OrganisationService {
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
            $configuration->refresh()->load(['transportService', 'vehicleTypes']);
            $after = $configuration->attributesToArray() + ['vehicle_types' => $configuration->vehicleTypes->pluck('public_id')->all()];
            $this->audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation-service.configured', OrganisationService::class, $configuration->public_id, $before, $after, $correlationId);

            return $configuration;
        });
    }
}
