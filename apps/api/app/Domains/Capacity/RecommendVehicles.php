<?php

namespace App\Domains\Capacity;

use App\Models\OrganisationService;
use App\Models\Vehicle;
use Illuminate\Validation\ValidationException;

final class RecommendVehicles
{
    public function __construct(private readonly AssessVehicleCapacity $assess) {}

    /** @param list<array<string,mixed>> $items @param list<string> $requiredEquipment @return array<string,mixed> */
    public function handle(int $providerOrganisationId, string $servicePublicId, array $items, bool $inventoryConfirmed, array $requiredEquipment = []): array
    {
        if (! $inventoryConfirmed) {
            throw ValidationException::withMessages(['inventory' => 'Confirm the inventory before requesting vehicle recommendations.']);
        }
        $service = OrganisationService::query()->where('organisation_id', $providerOrganisationId)->where('public_id', $servicePublicId)
            ->with(['transportService', 'vehicleTypes'])->firstOrFail();
        if (! $service->is_enabled || ! $service->transportService->is_active) {
            return ['recommendations' => [], 'rejection_reasons' => ['SERVICE_DISABLED'], 'availability_checked' => false];
        }
        $enabledTypeIds = array_map('intval', $service->vehicleTypes->modelKeys());
        $vehicleQuery = Vehicle::query()->where('vehicles.organisation_id', $providerOrganisationId)->where('vehicles.status', 'active')
            ->leftJoin('vehicle_types', 'vehicles.vehicle_type_id', '=', 'vehicle_types.id')
            ->where('vehicle_types.is_active', true)
            ->select(['vehicles.*', 'vehicle_types.name as recommendation_vehicle_type_name', 'vehicle_types.code as recommendation_vehicle_type_code', 'vehicle_types.is_active as recommendation_vehicle_type_active'])
            ->with('equipmentTypes:id,code')->orderBy('vehicles.id');
        if ($enabledTypeIds !== []) {
            $vehicleQuery->whereIn('vehicles.vehicle_type_id', $enabledTypeIds);
        }
        $vehicles = $vehicleQuery->get();
        $recommendations = [];
        $rejections = [];
        foreach ($vehicles as $vehicle) {
            $typeEnabled = filter_var($vehicle->getAttribute('recommendation_vehicle_type_active'), FILTER_VALIDATE_BOOLEAN)
                && ($enabledTypeIds === [] || in_array((int) $vehicle->getAttribute('vehicle_type_id'), $enabledTypeIds, true));
            $equipmentCodes = $vehicle->equipmentTypes->pluck('code')->all();
            $assessment = $this->assess->assess($vehicle->getAttributes() + ['equipment_codes' => $equipmentCodes], $items, $requiredEquipment, $typeEnabled);
            if (in_array($assessment['status'], ['suitable_for_indicative_quotation', 'manual_assessment_required'], true)) {
                $recommendations[] = ['vehicle_id' => $vehicle->public_id, 'registration_number' => $vehicle->registration_number,
                    'vehicle_type' => $vehicle->getAttribute('recommendation_vehicle_type_name'),
                    'vehicle_type_code' => $vehicle->getAttribute('recommendation_vehicle_type_code'), ...$assessment,
                    'status' => $assessment['status']];
            } else {
                $rejections[] = ['vehicle_id' => $vehicle->public_id, 'reasons' => $assessment['reasons'],
                    'uncertainty_indicators' => $assessment['uncertainty_indicators'], 'status' => $assessment['status']];
            }
        }

        return ['recommendations' => $recommendations, 'rejections' => $rejections,
            'rejection_reasons' => $recommendations === [] ? ['NO_SUITABLE_VEHICLE'] : [], 'availability_checked' => false,
            'availability_note' => 'Physical capacity is indicative and does not reserve or check schedule availability.'];
    }
}
