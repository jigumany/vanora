<?php

namespace App\Http\Controllers\Api\V1\Geography;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Geography\CoverageCheck;
use App\Domains\Geography\PostcodeGeocoder;
use App\Domains\Websites\InvalidateWebsiteCache;
use App\Http\Controllers\Controller;
use App\Http\Requests\Geography\CoverageRequest;
use App\Http\Requests\Geography\ServiceAreaRequest;
use App\Http\Resources\Geography\ServiceAreaResource;
use App\Models\Depot;
use App\Models\OrganisationService;
use App\Models\ServiceArea;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ServiceAreaController extends Controller
{
    public function index(Request $request)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('viewAny', [ServiceArea::class, $context]);

        return ServiceAreaResource::collection($this->query($context)->orderBy('service_areas.id')->paginate(20));
    }

    public function show(Request $request, string $organisation, string $area): ServiceAreaResource
    {
        $context = $request->attributes->get(TenantContext::class);
        $entry = $this->query($context)->where('service_areas.public_id', $area)->firstOrFail();
        Gate::authorize('view', [$entry, $context]);

        return new ServiceAreaResource($entry);
    }

    public function store(ServiceAreaRequest $request, RecordAuditEvent $audit, InvalidateWebsiteCache $websiteCache)
    {
        return $this->save($request, $audit, $websiteCache, null);
    }

    public function update(ServiceAreaRequest $request, RecordAuditEvent $audit, InvalidateWebsiteCache $websiteCache, string $organisation, string $area)
    {
        return $this->save($request, $audit, $websiteCache, $area);
    }

    public function check(CoverageRequest $request, CoverageCheck $coverage, PostcodeGeocoder $geocoder)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('viewAny', [ServiceArea::class, $context]);
        $data = $request->validated();
        $service = OrganisationService::query()->where('organisation_id', $context->organisation->getKey())
            ->where('public_id', $data['service_id'])->with('transportService')->firstOrFail();
        if (! $service->is_enabled || ! $service->transportService->is_active) {
            return response()->json(['eligible' => false, 'collection_covered' => false, 'delivery_covered' => false, 'reasons' => ['service_disabled']]);
        }

        foreach (['collection', 'delivery'] as $point) {
            $hasLongitude = isset($data[$point]['longitude']);
            $hasLatitude = isset($data[$point]['latitude']);
            if ($hasLongitude !== $hasLatitude) {
                throw ValidationException::withMessages([$point => 'Coordinates must be supplied as a pair.']);
            }
            if (! $hasLongitude) {
                $data[$point] = [...$data[$point], ...$geocoder->locate($data[$point]['postcode'])];
            }
        }

        return response()->json($coverage->forOrganisation($context->organisation->getKey(), $data['collection'], $data['delivery']));
    }

    private function save(ServiceAreaRequest $request, RecordAuditEvent $audit, InvalidateWebsiteCache $websiteCache, ?string $publicId)
    {
        $context = $request->attributes->get(TenantContext::class);
        $entry = DB::transaction(function () use ($request, $audit, $context, $publicId): ServiceArea {
            $area = $publicId === null ? new ServiceArea : ServiceArea::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            Gate::authorize($area->exists ? 'update' : 'create', [$area->exists ? $area : ServiceArea::class, $context]);
            $data = $request->validated();
            $coverageType = $data['coverage_type'] ?? $area->coverage_type;
            foreach (match ($coverageType) {
                'radius' => ['depot_id', 'radius_metres'],
                'postcode' => ['postcode_pattern'],
                'polygon' => ['polygon_geojson'],
                default => [],
            } as $field) {
                if (! array_key_exists($field, $data) && ! $area->exists) {
                    throw ValidationException::withMessages([$field => 'The selected coverage type requires this value.']);
                }
                if (! array_key_exists($field, $data) && $area->exists && ($data['coverage_type'] ?? $area->coverage_type) !== $area->coverage_type) {
                    throw ValidationException::withMessages([$field => 'Provide the configuration for the new coverage type.']);
                }
            }
            $depotId = null;
            if ($coverageType === 'radius') {
                $depotPublicId = $data['depot_id'] ?? null;
                if ($depotPublicId === null && $area->exists && $area->depot_id !== null) {
                    $depotId = (int) $area->depot_id;
                } else {
                    $depot = Depot::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $depotPublicId)->firstOrFail();
                    if ($depot->status->value !== 'active') {
                        throw ValidationException::withMessages(['depot_id' => 'The depot must be active.']);
                    }
                    $depotId = $depot->getKey();
                }
            }
            $before = $area->exists ? $area->only(['name', 'coverage_type', 'purpose', 'is_active', 'depot_id', 'radius_metres', 'postcode_pattern']) + ['polygon_geojson' => $area->getRawOriginal('polygon_geojson')] : null;
            if ($coverageType === 'polygon' && isset($data['polygon_geojson'])) {
                try {
                    $valid = DB::selectOne('SELECT ST_IsValid(ST_GeomFromGeoJSON(?)) AND NOT ST_IsEmpty(ST_GeomFromGeoJSON(?)) AND ST_GeometryType(ST_GeomFromGeoJSON(?)) = \'ST_Polygon\' AS valid', [json_encode($data['polygon_geojson'], JSON_THROW_ON_ERROR), json_encode($data['polygon_geojson'], JSON_THROW_ON_ERROR), json_encode($data['polygon_geojson'], JSON_THROW_ON_ERROR)]);
                } catch (\Throwable) {
                    throw ValidationException::withMessages(['polygon_geojson' => 'Provide a valid GeoJSON polygon.']);
                }
                if (! $valid->valid) {
                    throw ValidationException::withMessages(['polygon_geojson' => 'The polygon boundary is invalid.']);
                }
                $coordinateCheck = DB::selectOne('SELECT NOT EXISTS (SELECT 1 FROM ST_DumpPoints(ST_GeomFromGeoJSON(?)) AS dumped(path, point) WHERE ST_X(dumped.point) NOT BETWEEN -180 AND 180 OR ST_Y(dumped.point) NOT BETWEEN -90 AND 90) AS valid', [json_encode($data['polygon_geojson'], JSON_THROW_ON_ERROR)]);
                if (! $coordinateCheck->valid) {
                    throw ValidationException::withMessages(['polygon_geojson' => 'Polygon coordinates must be WGS84 longitude and latitude.']);
                }
                $bounds = DB::selectOne('SELECT ST_XMin(ST_Envelope(ST_GeomFromGeoJSON(?))) AS min_x, ST_XMax(ST_Envelope(ST_GeomFromGeoJSON(?))) AS max_x, ST_YMin(ST_Envelope(ST_GeomFromGeoJSON(?))) AS min_y, ST_YMax(ST_Envelope(ST_GeomFromGeoJSON(?))) AS max_y', [json_encode($data['polygon_geojson'], JSON_THROW_ON_ERROR), json_encode($data['polygon_geojson'], JSON_THROW_ON_ERROR), json_encode($data['polygon_geojson'], JSON_THROW_ON_ERROR), json_encode($data['polygon_geojson'], JSON_THROW_ON_ERROR)]);
                if ($bounds->min_x < -180 || $bounds->max_x > 180 || $bounds->min_y < -90 || $bounds->max_y > 90) {
                    throw ValidationException::withMessages(['polygon_geojson' => 'Polygon coordinates must be WGS84 longitude and latitude.']);
                }
            }
            $polygon = $coverageType === 'polygon' && isset($data['polygon_geojson'])
                ? DB::raw('ST_SetSRID(ST_GeomFromGeoJSON('.DB::connection()->getPdo()->quote(json_encode($data['polygon_geojson'], JSON_THROW_ON_ERROR)).'), 4326)')
                : ($coverageType === 'polygon' ? DB::raw('polygon') : null);
            $area->forceFill(['organisation_id' => $context->organisation->getKey(), 'name' => $data['name'] ?? $area->name,
                'coverage_type' => $coverageType, 'purpose' => $data['purpose'] ?? $area->purpose, 'is_active' => $data['is_active'] ?? ($area->is_active ?? true),
                'depot_id' => $coverageType === 'radius' ? ($depotId ?? $area->depot_id) : null,
                'radius_metres' => $coverageType === 'radius' ? ($data['radius_metres'] ?? $area->radius_metres) : null,
                'postcode_pattern' => $coverageType === 'postcode' ? ($data['postcode_pattern'] ?? $area->postcode_pattern) : null,
                'polygon' => $coverageType === 'polygon' ? $polygon : null])->save();
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), $publicId === null ? 'service-area.created' : 'service-area.updated', ServiceArea::class, $area->public_id, $before, $area->fresh()->only(['name', 'coverage_type', 'purpose', 'is_active', 'depot_id', 'radius_metres', 'postcode_pattern']), $request->attributes->get('request_id'));

            return $this->query($context)->where('service_areas.id', $area->getKey())->firstOrFail();
        });

        $websiteCache->handle((int) $context->organisation->getKey());

        return (new ServiceAreaResource($entry))->response()->setStatusCode($publicId === null ? 201 : 200);
    }

    private function query(TenantContext $context)
    {
        return ServiceArea::query()->where('service_areas.organisation_id', $context->organisation->getKey())
            ->leftJoin('depots', function ($join): void {
                $join->on('depots.id', '=', 'service_areas.depot_id')->on('depots.organisation_id', '=', 'service_areas.organisation_id');
            })
            ->select('service_areas.*', 'depots.public_id as depot_public_id')->selectRaw('ST_AsGeoJSON(service_areas.polygon) AS polygon_geojson');
    }
}
