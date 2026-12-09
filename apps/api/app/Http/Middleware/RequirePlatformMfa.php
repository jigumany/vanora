<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePlatformMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $verified = $request->user()?->getRawOriginal('two_factor_confirmed_at') !== null;
        $nonproduction = app()->environment(['local', 'testing']);
        $localBypass = (bool) config('vanora.allow_unverified_platform_access_in_nonproduction');
        // Enrollment alone does not prove that this session passed an MFA challenge.
        // Keep privileged production access closed until that lifecycle exists.
        abort_unless($nonproduction && ($verified || $localBypass), 403, 'Verified multi-factor authentication is required for platform administration.');

        return $next($request);
    }
}
