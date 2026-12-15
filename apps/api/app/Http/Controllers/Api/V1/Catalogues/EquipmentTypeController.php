<?php

namespace App\Http\Controllers\Api\V1\Catalogues;

use App\Domains\Fleet\Actions\SaveEquipmentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\EquipmentTypeRequest;
use App\Http\Resources\Catalogues\EquipmentTypeResource;
use App\Models\EquipmentType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class EquipmentTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', EquipmentType::class);

        return EquipmentTypeResource::collection(EquipmentType::query()->orderBy('display_order')->orderBy('code')->paginate(30));
    }

    public function store(EquipmentTypeRequest $request, SaveEquipmentType $save): JsonResponse
    {
        return (new EquipmentTypeResource($save->handle($request->user(), $request->validated(), null, $request->attributes->get('request_id'))))->response()->setStatusCode(201);
    }

    public function update(EquipmentTypeRequest $request, SaveEquipmentType $save, string $entry): EquipmentTypeResource
    {
        return new EquipmentTypeResource($save->handle($request->user(), $request->validated(), $entry, $request->attributes->get('request_id')));
    }
}
