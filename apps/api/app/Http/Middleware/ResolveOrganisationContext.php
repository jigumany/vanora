<?php

namespace App\Http\Middleware;

use App\Domains\AccessControl\TenantContext;
use App\Enums\MembershipStatus;
use App\Enums\OrganisationStatus;
use App\Enums\UserStatus;
use App\Models\Organisation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveOrganisationContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && UserStatus::tryFrom((string) $user->getRawOriginal('status')) === UserStatus::Active, 403);
        $key = $request->route('organisation');
        $organisation = Organisation::query()->where('public_id', $key)->firstOrFail();
        abort_if(OrganisationStatus::tryFrom((string) $organisation->getRawOriginal('status')) !== OrganisationStatus::Active, 403);
        $membership = $organisation->memberships()
            ->where('user_id', $user->getKey())
            ->where('status', MembershipStatus::Active->value)
            ->firstOrFail();

        $request->attributes->set(TenantContext::class, new TenantContext($organisation, $user, $membership));

        try {
            return $next($request);
        } finally {
            $request->attributes->remove(TenantContext::class);
        }
    }
}
