<?php

namespace App\Http\Controllers\Api\V1\Fleet;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Websites\InvalidateWebsiteCache;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fleet\VehicleRequest;
use App\Http\Resources\Fleet\VehicleResource;
use App\Models\Depot;
use App\Models\Vehicle;
use App\Models\VehicleType;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VehicleController extends Controller
{
    public function activate(Request $request, RecordAuditEvent $audit, string $organisation, string $vehicle): VehicleResource
    {
        return $this->transition($request, $audit, $vehicle, 'active');
    }

    public function deactivate(Request $request, RecordAuditEvent $audit, string $organisation, string $vehicle): VehicleResource
    {
        return $this->transition($request, $audit, $vehicle, 'inactive');
    }

    public function retire(Request $request, RecordAuditEvent $audit, string $organisation, string $vehicle): VehicleResource
    {
        return $this->transition($request, $audit, $vehicle, 'retired');
    }

    public function maintenance(Request $request, RecordAuditEvent $audit, string $organisation, string $vehicle): VehicleResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:120'], 'starts_at' => ['sometimes', 'required_with:ends_at', 'date'], 'ends_at' => ['sometimes', 'required_with:starts_at', 'date', 'after:starts_at']]);

        return $this->transition($request, $audit, $vehicle, 'maintenance', $data);
    }

    private function transition(Request $request, RecordAuditEvent $audit, string $vehicle, string $status, array $maintenance = []): VehicleResource
    {
        $context = $request->attributes->get(TenantContext::class);
        $entry = DB::transaction(function () use ($request, $audit, $context, $vehicle, $status, $maintenance): Vehicle {
            $entry = Vehicle::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $vehicle)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', [$entry, $context]);
            if ($entry->status === 'retired' && $status !== 'retired') {
                abort(409, 'Retired vehicles cannot be reactivated.');
            }
            if ($status === 'active' && ! $entry->capacity_verified) {
                throw ValidationException::withMessages(['status' => 'Verify actual vehicle capacity before activation.']);
            }
            $transitions = ['draft' => ['active', 'inactive', 'retired'], 'active' => ['inactive', 'maintenance', 'retired'], 'inactive' => ['active', 'maintenance', 'retired'], 'maintenance' => ['active', 'inactive', 'retired'], 'retired' => ['retired']];
            if (! in_array($status, $transitions[$entry->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'This vehicle status transition is not allowed.']);
            }
            $before = $entry->attributesToArray();
            $entry->forceFill(['status' => $status])->save();
            if ($status === 'maintenance' && isset($maintenance['starts_at'], $maintenance['ends_at'])) {
                DB::table('availability_exceptions')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $context->organisation->getKey(), 'resource_type' => 'vehicle', 'resource_id' => $entry->getKey(),
                    'kind' => 'unavailable', 'reason' => $maintenance['reason'], 'starts_at' => CarbonImmutable::parse($maintenance['starts_at'])->utc(), 'ends_at' => CarbonImmutable::parse($maintenance['ends_at'])->utc(), 'created_at' => now(), 'updated_at' => now()]);
            }
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'vehicle.status.changed', Vehicle::class, $entry->public_id, $before, $entry->attributesToArray(), $request->attributes->get('request_id'), $maintenance['reason'] ?? null);

            return $this->query($context)->where('vehicles.id', $entry->getKey())->firstOrFail();
        });
        app(InvalidateWebsiteCache::class)->handle((int) $context->organisation->getKey());

        return new VehicleResource($entry);
    }

    public function index(Request $request)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('viewAny', [Vehicle::class, $context]);

        return VehicleResource::collection($this->query($context)->orderBy('vehicles.id')->paginate(20));
    }

    public function show(Request $request, string $organisation, string $vehicle): VehicleResource
    {
        $context = $request->attributes->get(TenantContext::class);
        $entry = $this->query($context)->where('vehicles.public_id', $vehicle)->firstOrFail();
        Gate::authorize('view', [$entry, $context]);

        return new VehicleResource($entry);
    }

    public function store(VehicleRequest $request, RecordAuditEvent $audit)
    {
        return $this->save($request, $audit, null);
    }

    public function update(VehicleRequest $request, RecordAuditEvent $audit, string $organisation, string $vehicle)
    {
        return $this->save($request, $audit, $vehicle);
    }

    private function save(VehicleRequest $request, RecordAuditEvent $audit, ?string $publicId)
    {
        $context = $request->attributes->get(TenantContext::class);
        $entry = DB::transaction(function () use ($request, $audit, $context, $publicId): Vehicle {
            $vehicle = $publicId === null ? new Vehicle : Vehicle::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            Gate::authorize($vehicle->exists ? 'update' : 'create', [$vehicle->exists ? $vehicle : Vehicle::class, $context]);
            $data = $request->validated();
            $capacityValue = static fn (string $field): mixed => array_key_exists($field, $data) ? $data[$field] : ($vehicle->getAttribute($field));
            if (($data['status'] ?? $vehicle->status ?? 'draft') === 'active' && ! ($data['capacity_verified'] ?? $vehicle->capacity_verified ?? false)) {
                throw ValidationException::withMessages(['capacity_verified' => 'Verify actual vehicle capacity before activation.']);
            }
            if (($data['capacity_verified'] ?? $vehicle->capacity_verified ?? false) && collect(['internal_length_mm', 'internal_width_mm', 'internal_height_mm', 'usable_payload_grams'])->contains(fn (string $field): bool => ! $capacityValue($field))) {
                throw ValidationException::withMessages(['capacity_verified' => 'Record actual internal dimensions and usable payload before verifying capacity.']);
            }
            $websiteVisible = $data['website_visible'] ?? $vehicle->website_visible ?? false;
            $willBeActive = $data['status'] ?? $vehicle->status ?? 'draft';
            $capacityVerified = $data['capacity_verified'] ?? $vehicle->capacity_verified ?? false;
            if ($websiteVisible && ($willBeActive !== 'active' || ! $capacityVerified)) {
                if (($data['website_visible'] ?? false) === true) {
                    throw ValidationException::withMessages(['website_visible' => 'Only active vehicles with verified capacity can be shown on the public website.']);
                }
                $data['website_visible'] = false;
            }
            if ($vehicle->exists && $vehicle->status === 'retired' && ($data['status'] ?? 'retired') !== 'retired') {
                throw ValidationException::withMessages(['status' => 'A retired vehicle cannot be reactivated.']);
            }
            if ($vehicle->exists && isset($data['status']) && $data['status'] !== $vehicle->status) {
                $transitions = ['draft' => ['active', 'inactive', 'retired'], 'active' => ['inactive', 'maintenance', 'retired'], 'inactive' => ['active', 'maintenance', 'retired'], 'maintenance' => ['active', 'inactive', 'retired'], 'retired' => ['retired']];
                if (! in_array($data['status'], $transitions[$vehicle->status] ?? [], true)) {
                    throw ValidationException::withMessages(['status' => 'This vehicle status transition is not allowed.']);
                }
            }
            if (array_key_exists('vehicle_type_id', $data)) {
                $type = VehicleType::query()->where('public_id', $data['vehicle_type_id'])->firstOrFail();
                if (! $type->is_active && (! $vehicle->exists || $vehicle->vehicle_type_id !== $type->getKey())) {
                    throw ValidationException::withMessages(['vehicle_type_id' => 'The vehicle type is inactive.']);
                }
                $data['vehicle_type_id'] = $type->getKey();
            }
            if (array_key_exists('depot_id', $data)) {
                $depot = $data['depot_id'] === null ? null : Depot::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $data['depot_id'])->firstOrFail();
                if ($depot !== null && $depot->status->value !== 'active') {
                    throw ValidationException::withMessages(['depot_id' => 'The depot is inactive.']);
                }
                $data['depot_id'] = $depot?->getKey();
            }
            $before = $vehicle->exists ? $vehicle->attributesToArray() : null;
            $vehicle->forceFill($data + ['organisation_id' => $context->organisation->getKey()])->save();
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), $publicId === null ? 'vehicle.registered' : 'vehicle.updated', Vehicle::class, $vehicle->public_id, $before, $vehicle->attributesToArray(), $request->attributes->get('request_id'));

            return $this->query($context)->where('vehicles.id', $vehicle->getKey())->firstOrFail();
        });
        app(InvalidateWebsiteCache::class)->handle((int) $request->attributes->get(TenantContext::class)->organisation->getKey());

        return (new VehicleResource($entry))->response()->setStatusCode($publicId === null ? 201 : 200);
    }

    private function query(TenantContext $context)
    {
        return Vehicle::query()->where('vehicles.organisation_id', $context->organisation->getKey())->with('equipmentTypes')
            ->join('vehicle_types', 'vehicle_types.id', '=', 'vehicles.vehicle_type_id')
            ->leftJoin('depots', function ($join): void {
                $join->on('depots.id', '=', 'vehicles.depot_id')->on('depots.organisation_id', '=', 'vehicles.organisation_id');
            })
            ->select('vehicles.*', 'vehicle_types.public_id as vehicle_type_public_id', 'depots.public_id as depot_public_id');
    }
}
