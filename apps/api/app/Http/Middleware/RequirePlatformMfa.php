<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePlatformMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('mfa.enforcement_enabled', true)) {
            return $next($request);
        }

        $user = $request->user();
        $verified = $user instanceof User && $user->two_factor_confirmed_at !== null && $request->hasSession()
            && $request->session()->get('mfa.user_id') === $user->getKey()
            && $request->session()->get('mfa.version') === (int) $user->two_factor_version
            && (int) $request->session()->get('mfa.verified_at', 0) >= now()->subHours((int) config('mfa.session_max_hours'))->timestamp;
        abort_unless($verified, 403, 'A completed MFA challenge in this session is required for platform administration.');

        return $next($request);
    }
}
