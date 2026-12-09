<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domains\Platform\Actions\ChangeOrganisationOperationalStatus;
use App\Domains\Platform\Actions\ChangeOrganisationVerification;
use App\Enums\OrganisationStatus;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformOrganisationTransitionRequest;
use App\Http\Resources\Organisations\OrganisationResource;
use App\Models\Organisation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PlatformOrganisationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Organisation::class);

        return OrganisationResource::collection(Organisation::query()->orderByDesc('created_at')->paginate(20))->response();
    }

    public function show(Request $request, string $organisationId): OrganisationResource
    {
        $organisation = $this->organisation($organisationId);
        Gate::authorize('platformView', $organisation);

        return new OrganisationResource($organisation);
    }

    public function review(PlatformOrganisationTransitionRequest $request, ChangeOrganisationVerification $change, string $organisationId): OrganisationResource
    {
        $organisation = $this->organisation($organisationId);
        Gate::authorize('platformReview', $organisation);

        return new OrganisationResource($change->handle($organisation->public_id, $request->user(), VerificationStatus::UnderReview, $request->validated('reason'), $request->attributes->get('request_id')));
    }

    public function requestInformation(PlatformOrganisationTransitionRequest $request, ChangeOrganisationVerification $change, string $organisationId): OrganisationResource
    {
        $data = $request->validated();
        $organisation = $this->organisation($organisationId);
        Gate::authorize('platformReview', $organisation);

        return new OrganisationResource($change->handle($organisation->public_id, $request->user(), VerificationStatus::MoreInformationRequired, $data['reason'], $request->attributes->get('request_id')));
    }

    public function approve(PlatformOrganisationTransitionRequest $request, ChangeOrganisationVerification $change, string $organisationId): OrganisationResource
    {
        $organisation = $this->organisation($organisationId);
        Gate::authorize('platformApprove', $organisation);

        return new OrganisationResource($change->handle($organisation->public_id, $request->user(), VerificationStatus::Approved, $request->validated('reason'), $request->attributes->get('request_id')));
    }

    public function reject(PlatformOrganisationTransitionRequest $request, ChangeOrganisationVerification $change, string $organisationId): OrganisationResource
    {
        $data = $request->validated();
        $organisation = $this->organisation($organisationId);
        Gate::authorize('platformReview', $organisation);

        return new OrganisationResource($change->handle($organisation->public_id, $request->user(), VerificationStatus::Rejected, $data['reason'], $request->attributes->get('request_id')));
    }

    public function suspend(PlatformOrganisationTransitionRequest $request, ChangeOrganisationOperationalStatus $change, string $organisationId): OrganisationResource
    {
        return $this->operationalTransition($request, $change, $organisationId, OrganisationStatus::Suspended);
    }

    public function reactivate(PlatformOrganisationTransitionRequest $request, ChangeOrganisationOperationalStatus $change, string $organisationId): OrganisationResource
    {
        return $this->operationalTransition($request, $change, $organisationId, OrganisationStatus::Active);
    }

    private function operationalTransition(PlatformOrganisationTransitionRequest $request, ChangeOrganisationOperationalStatus $change, string $organisationId, OrganisationStatus $status): OrganisationResource
    {
        $data = $request->validated();
        $organisation = $this->organisation($organisationId);
        Gate::authorize('platformSuspend', $organisation);

        return new OrganisationResource($change->handle($organisation->public_id, $request->user(), $status, $data['reason'], $request->attributes->get('request_id')));
    }

    private function organisation(string $publicId): Organisation
    {
        return Organisation::query()->where('public_id', $publicId)->firstOrFail();
    }
}
