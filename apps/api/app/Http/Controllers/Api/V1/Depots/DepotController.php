<?php

namespace App\Http\Controllers\Api\V1\Depots;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Depots\Actions\SaveDepot;
use App\Domains\Geography\PostcodeGeocoder;
use App\Enums\DepotStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Depots\DepotRequest;
use App\Http\Resources\Depots\DepotResource;
use App\Models\Depot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class DepotController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('viewAny', [Depot::class, $context]);

        return DepotResource::collection(Depot::query()->where('organisation_id', $context->organisation->getKey())
            ->select('depots.*')->selectRaw('ST_X(location) AS longitude, ST_Y(location) AS latitude')->orderBy('id')->paginate(20));
    }

    public function store(DepotRequest $request, SaveDepot $save, PostcodeGeocoder $geocoder): JsonResponse
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('create', [Depot::class, $context]);
        $data = $request->validated();
        if (! isset($data['longitude'], $data['latitude'])) {
            $data = [...$data, ...$geocoder->locate($data['postcode'], permanent: true)];
        }

        return (new DepotResource($save->handle($context, $data, null, $request->attributes->get('request_id'))))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $organisation, string $depot): DepotResource
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        $entry = Depot::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $depot)
            ->select('depots.*')->selectRaw('ST_X(location) AS longitude, ST_Y(location) AS latitude')->firstOrFail();
        Gate::authorize('view', [$entry, $context]);

        return new DepotResource($entry);
    }

    public function update(DepotRequest $request, SaveDepot $save, PostcodeGeocoder $geocoder, string $organisation, string $depot): DepotResource
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        $entry = Depot::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $depot)->firstOrFail();
        Gate::authorize('update', [$entry, $context]);
        $data = $request->validated();
        if (array_key_exists('postcode', $data)) {
            $data = [...$data, ...$geocoder->locate($data['postcode'], permanent: true)];
        }

        return new DepotResource($save->handle($context, $data, $depot, $request->attributes->get('request_id')));
    }

    public function primary(Request $request, SaveDepot $save, string $organisation, string $depot): DepotResource
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);

        return new DepotResource($save->handle($context, ['is_primary' => true], $depot, $request->attributes->get('request_id')));
    }

    public function deactivate(Request $request, SaveDepot $save, string $organisation, string $depot): DepotResource
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);

        return new DepotResource($save->handle($context, ['status' => DepotStatus::Inactive], $depot, $request->attributes->get('request_id')));
    }
}
