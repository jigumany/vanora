<?php

namespace App\Http\Middleware;

use App\Domains\Identity\Actions\RevokeUserSessions;
use App\Domains\Identity\RequiresMfa;
use App\Enums\UserStatus;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function __construct(private readonly RevokeUserSessions $revokeSessions, private readonly RequiresMfa $requiresMfa) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || UserStatus::tryFrom((string) $user->getRawOriginal('status')) !== UserStatus::Active) {
            if ($user) {
                $this->revokeSessions->handle($user);
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            }
            abort(403);
        }

        if ($this->requiresMfa->check($user) && ! $this->mfaSessionIsVerified($request, $user)
            && ! $request->is('api/v1/auth/mfa/*')
            && ! $request->is('api/v1/auth/me')
            && ! $request->is('api/v1/auth/logout')) {
            abort(403, 'Complete multi-factor authentication for this session.');
        }

        return $next($request);
    }

    private function mfaSessionIsVerified(Request $request, User $user): bool
    {
        return $user->two_factor_confirmed_at !== null
            && $request->hasSession()
            && $request->session()->get('mfa.user_id') === $user->getKey()
            && $request->session()->get('mfa.version') === (int) $user->two_factor_version
            && (int) $request->session()->get('mfa.verified_at', 0) >= now()->subHours((int) config('mfa.session_max_hours'))->timestamp;
    }
}
