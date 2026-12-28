<?php

namespace App\Http\Controllers\Api\V1\Organisations;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Organisations\Actions\ManageMembership;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Organisations\Actions\TransferOrganisationOwnership;
use App\Domains\Organisations\Actions\UpdateOrganisationProfile;
use App\Domains\Websites\InvalidateWebsiteCache;
use App\Enums\UserStatus;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organisations\StoreOrganisationRequest;
use App\Http\Requests\Organisations\TransferOwnershipRequest;
use App\Http\Requests\Organisations\UpdateMembershipRequest;
use App\Http\Requests\Organisations\UpdateOrganisationRequest;
use App\Http\Resources\Organisations\MembershipResource;
use App\Http\Resources\Organisations\OrganisationResource;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OrganisationController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(UserStatus::tryFrom((string) $request->user()?->getRawOriginal('status')) === UserStatus::Active, 403);

        $userId = $request->user()->getKey();
        $organisations = $request->user()->organisations()
            ->wherePivot('status', 'active')
            ->with(['memberships' => fn ($query) => $query->where('user_id', $userId)->where('status', 'active')->with('role.permissions')])
            ->paginate(20);

        return OrganisationResource::collection($organisations);
    }

    public function store(StoreOrganisationRequest $request, RegisterOrganisation $register): JsonResponse
    {
        abort_unless(UserStatus::tryFrom((string) $request->user()->getRawOriginal('status')) === UserStatus::Active, 403);
        $organisation = $register->handle($request->user(), $request->validated(), $request->attributes->get('request_id'));

        return (new OrganisationResource($organisation))->response()->setStatusCode(201);
    }

    public function show(Request $request): OrganisationResource
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('view', [$context->organisation, $context->membership]);

        return new OrganisationResource($context->organisation);
    }

    public function update(UpdateOrganisationRequest $request, UpdateOrganisationProfile $update, InvalidateWebsiteCache $websiteCache): OrganisationResource
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('update', [$context->organisation, $context->membership]);
        $organisation = $update->handle($context->organisation, $context->user, $request->validated(), $request->attributes->get('request_id'));
        $websiteCache->handle((int) $organisation->getKey());

        return new OrganisationResource($organisation);
    }

    public function submit(Request $request, InvalidateWebsiteCache $websiteCache): JsonResponse
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('submit', [$context->organisation, $context->membership]);
        DB::transaction(function () use ($context, $request): void {
            $organisation = Organisation::query()->whereKey($context->organisation->getKey())->lockForUpdate()->firstOrFail();
            $verificationStatus = VerificationStatus::tryFrom((string) $organisation->getRawOriginal('verification_status'));
            abort_unless($verificationStatus === VerificationStatus::Draft || $verificationStatus === VerificationStatus::MoreInformationRequired, 409);
            $before = $verificationStatus->value;
            $organisation->forceFill(['verification_status' => VerificationStatus::Submitted])->save();
            DB::table('audit_events')->insert([
                'id' => (string) Str::ulid(),
                'organisation_id' => $organisation->getKey(),
                'actor_id' => $context->user->getKey(),
                'action' => 'organisation.submitted',
                'subject_type' => Organisation::class,
                'subject_id' => $organisation->public_id,
                'before' => json_encode(['verification_status' => $before], JSON_THROW_ON_ERROR),
                'after' => json_encode(['verification_status' => 'submitted'], JSON_THROW_ON_ERROR),
                'correlation_id' => $request->attributes->get('request_id'),
                'metadata' => '{}',
                'recorded_at' => now(),
            ]);
        });
        $websiteCache->handle((int) $context->organisation->getKey());

        return response()->json(['status' => 'submitted']);
    }

    public function members(Request $request): JsonResponse
    {
        $context = $this->context($request);
        Gate::authorize('membersView', [$context->organisation, $context->membership]);
        $memberships = $context->organisation->memberships()->with(['role.permissions', 'user'])->orderBy('id')->paginate(20);

        return MembershipResource::collection($memberships)->response();
    }

    public function showMember(Request $request, string $organisationId, string $membership): MembershipResource
    {
        $context = $this->context($request);
        Gate::authorize('membersView', [$context->organisation, $context->membership]);

        return new MembershipResource($this->member($context, $membership));
    }

    public function updateMember(UpdateMembershipRequest $request, ManageMembership $manage, string $organisationId, string $membership): MembershipResource
    {
        $context = $this->context($request);
        Gate::authorize('membersUpdate', [$context->organisation, $context->membership]);

        return new MembershipResource($manage->handle($context->organisation, $context->user, $this->member($context, $membership), 'role', $request->validated('role'), $request->attributes->get('request_id')));
    }

    public function suspendMember(Request $request, ManageMembership $manage, string $organisationId, string $membership): MembershipResource
    {
        return $this->membershipTransition($request, $membership, $manage, 'suspend');
    }

    public function reactivateMember(Request $request, ManageMembership $manage, string $organisationId, string $membership): MembershipResource
    {
        return $this->membershipTransition($request, $membership, $manage, 'reactivate');
    }

    public function revokeMember(Request $request, ManageMembership $manage, string $organisationId, string $membership): JsonResponse
    {
        $context = $this->context($request);
        Gate::authorize('membersRevoke', [$context->organisation, $context->membership]);
        $manage->handle($context->organisation, $context->user, $this->member($context, $membership), 'revoke', null, $request->attributes->get('request_id'));

        return response()->json(status: 204);
    }

    public function leave(Request $request, ManageMembership $manage): JsonResponse
    {
        $context = $this->context($request);
        $manage->handle($context->organisation, $context->user, $context->membership, 'leave', null, $request->attributes->get('request_id'));

        return response()->json(status: 204);
    }

    public function transferOwnership(TransferOwnershipRequest $request, TransferOrganisationOwnership $transfer): MembershipResource
    {
        $context = $this->context($request);
        Gate::authorize('ownershipTransfer', [$context->organisation, $context->membership]);
        $target = $this->member($context, $request->validated('membership_id'));

        return new MembershipResource($transfer->handle($context->organisation, $context->user, $target, $request->attributes->get('request_id')));
    }

    private function membershipTransition(Request $request, string $membership, ManageMembership $manage, string $operation): MembershipResource
    {
        $context = $this->context($request);
        Gate::authorize('membersUpdate', [$context->organisation, $context->membership]);

        return new MembershipResource($manage->handle($context->organisation, $context->user, $this->member($context, $membership), $operation, null, $request->attributes->get('request_id')));
    }

    private function member(TenantContext $context, string $publicId): OrganisationMembership
    {
        return $context->organisation->memberships()->with(['role', 'user'])->where('public_id', $publicId)->firstOrFail();
    }

    private function context(Request $request): TenantContext
    {
        /** @var TenantContext $context */
        $context = $request->attributes->get(TenantContext::class);

        return $context;
    }
}
