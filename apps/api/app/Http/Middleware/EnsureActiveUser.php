<?php

namespace App\Http\Middleware;

use App\Domains\Identity\Actions\RevokeUserSessions;
use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function __construct(private readonly RevokeUserSessions $revokeSessions) {}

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

        return $next($request);
    }
}
