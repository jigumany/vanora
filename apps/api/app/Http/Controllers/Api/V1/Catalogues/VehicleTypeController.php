<?php

namespace App\Http\Controllers\Api\V1\Catalogues;

use App\Domains\Fleet\Actions\SaveVehicleType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\VehicleTypeRequest;
use App\Http\Resources\Catalogues\VehicleTypeResource;
use App\Models\VehicleType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class VehicleTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', VehicleType::class);

        return VehicleTypeResource::collection(VehicleType::query()->orderBy('display_order')->orderBy('code')->paginate(30));
    }

    public function store(VehicleTypeRequest $request, SaveVehicleType $save): JsonResponse
    {
        return (new VehicleTypeResource($save->handle($request->user(), $request->validated(), null, $request->attributes->get('request_id'))))->response()->setStatusCode(201);
    }

    public function update(VehicleTypeRequest $request, SaveVehicleType $save, string $entry): VehicleTypeResource
    {
        return new VehicleTypeResource($save->handle($request->user(), $request->validated(), $entry, $request->attributes->get('request_id')));
    }
}
