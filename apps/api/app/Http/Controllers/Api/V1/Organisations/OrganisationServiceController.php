<?php

namespace App\Http\Controllers\Api\V1\Organisations;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Services\Actions\ConfigureOrganisationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organisations\ConfigureServiceRequest;
use App\Http\Resources\Organisations\OrganisationServiceResource;
use App\Models\OrganisationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrganisationServiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('viewAny', [OrganisationService::class, $context]);

        return OrganisationServiceResource::collection(OrganisationService::query()->where('organisation_id', $context->organisation->getKey())
            ->with(['transportService', 'vehicleTypes'])->orderBy('id')->paginate(20));
    }

    public function store(ConfigureServiceRequest $request, ConfigureOrganisationService $configure): JsonResponse
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);

        return (new OrganisationServiceResource($configure->handle($context, $request->validated(), null, $request->attributes->get('request_id'))))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $organisation, string $service): OrganisationServiceResource
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        $entry = OrganisationService::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $service)
            ->with(['transportService', 'vehicleTypes'])->firstOrFail();
        Gate::authorize('view', [$entry, $context]);

        return new OrganisationServiceResource($entry);
    }

    public function update(ConfigureServiceRequest $request, ConfigureOrganisationService $configure, string $organisation, string $service): OrganisationServiceResource
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);

        return new OrganisationServiceResource($configure->handle($context, $request->validated(), $service, $request->attributes->get('request_id')));
    }
}
