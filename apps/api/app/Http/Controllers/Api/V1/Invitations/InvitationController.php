<?php

namespace App\Http\Controllers\Api\V1\Invitations;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Organisations\Actions\AcceptOrganisationInvitation;
use App\Domains\Organisations\Actions\InviteOrganisationMember;
use App\Domains\Organisations\Actions\RevokeOrganisationInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invitations\AcceptInvitationRequest;
use App\Http\Requests\Organisations\InviteMemberRequest;
use App\Http\Resources\Organisations\InvitationResource;
use App\Http\Resources\Organisations\MembershipResource;
use App\Models\OrganisationInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InvitationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $context = $this->context($request);
        Gate::authorize('membersView', [$context->organisation, $context->membership]);

        return InvitationResource::collection($context->organisation->invitations()->with('role')->orderByDesc('created_at')->paginate(20))->response();
    }

    public function store(InviteMemberRequest $request, InviteOrganisationMember $invite): JsonResponse
    {
        $context = $this->context($request);
        Gate::authorize('invite', [$context->organisation, $context->membership]);
        $invitation = $invite->create($context->organisation, $context->user, $request->validated(), $request->attributes->get('request_id'));

        return (new InvitationResource($invitation))->response()->setStatusCode(201);
    }

    public function resend(Request $request, InviteOrganisationMember $invite, string $organisationId, string $invitation): InvitationResource
    {
        $context = $this->context($request);
        Gate::authorize('invite', [$context->organisation, $context->membership]);
        $model = $this->invitation($context, $invitation);

        return new InvitationResource($invite->resend($context->organisation, $context->user, $model, $request->attributes->get('request_id')));
    }

    public function revoke(Request $request, RevokeOrganisationInvitation $revoke, string $organisationId, string $invitation): InvitationResource
    {
        $context = $this->context($request);
        Gate::authorize('invite', [$context->organisation, $context->membership]);

        return new InvitationResource($revoke->handle($context->organisation, $context->user, $this->invitation($context, $invitation), $request->attributes->get('request_id')));
    }

    public function accept(AcceptInvitationRequest $request, AcceptOrganisationInvitation $accept): MembershipResource
    {
        abort_unless($request->user()->hasVerifiedEmail(), 403);
        $membership = $accept->handle($request->user(), $request->validated('invitation_id'), $request->validated('token'), $request->attributes->get('request_id'));

        return new MembershipResource($membership->load(['user', 'role']));
    }

    private function invitation(TenantContext $context, string $publicId): OrganisationInvitation
    {
        return $context->organisation->invitations()->with('role')->where('public_id', $publicId)->firstOrFail();
    }

    private function context(Request $request): TenantContext
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);

        return $context;
    }
}
