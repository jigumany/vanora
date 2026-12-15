<?php

namespace App\Http\Controllers\Api\V1\Fleet;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fleet\VehicleEquipmentRequest;
use App\Models\EquipmentType;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class VehicleEquipmentController extends Controller
{
    public function replace(VehicleEquipmentRequest $request, RecordAuditEvent $audit, string $organisation, string $vehicle)
    {
        $context = $request->attributes->get(TenantContext::class);

        return DB::transaction(function () use ($request, $audit, $context, $vehicle) {
            $entry = Vehicle::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $vehicle)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', [$entry, $context]);
            if ($entry->status === 'retired') {
                throw ValidationException::withMessages(['vehicle' => 'A retired vehicle cannot be changed.']);
            }
            $before = DB::table('vehicle_equipment')->where('vehicle_id', $entry->getKey())->get(['equipment_type_id', 'quantity'])->toArray();
            $rows = [];
            foreach ($request->validated()['equipment'] as $item) {
                $type = EquipmentType::query()->where('public_id', $item['id'])->firstOrFail();
                if (! $type->is_active) {
                    throw ValidationException::withMessages(['equipment' => 'An inactive equipment type cannot be added.']);
                }
                $rows[] = ['vehicle_id' => $entry->getKey(), 'equipment_type_id' => $type->getKey(), 'quantity' => $item['quantity'], 'notes' => $item['notes'] ?? null];
            }
            DB::table('vehicle_equipment')->where('vehicle_id', $entry->getKey())->delete();
            if ($rows !== []) {
                DB::table('vehicle_equipment')->insert($rows);
            }
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'vehicle.equipment.changed', Vehicle::class, $entry->public_id, ['equipment' => $before], ['equipment' => $rows], $request->attributes->get('request_id'));

            return response()->json(['equipment' => $rows]);
        });
    }
}
