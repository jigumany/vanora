<?php

namespace App\Http\Controllers\Api\V1\Catalogues;

use App\Domains\Services\Actions\SaveTransportService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\TransportServiceRequest;
use App\Http\Resources\Catalogues\TransportServiceResource;
use App\Models\TransportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TransportServiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', TransportService::class);

        return TransportServiceResource::collection(TransportService::query()->orderBy('display_order')->orderBy('code')->paginate(30));
    }

    public function store(TransportServiceRequest $request, SaveTransportService $save): JsonResponse
    {
        return (new TransportServiceResource($save->handle($request->user(), $request->validated(), null, $request->attributes->get('request_id'))))->response()->setStatusCode(201);
    }

    public function update(TransportServiceRequest $request, SaveTransportService $save, string $entry): TransportServiceResource
    {
        return new TransportServiceResource($save->handle($request->user(), $request->validated(), $entry, $request->attributes->get('request_id')));
    }
}
