<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Authentication is exposed only through the versioned, guarded API.
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('platform.access.manage', fn (User $user): bool => $user->platformRoles()->where('key', 'platform.super_administrator')->exists());
        Gate::define('platform.audit.view', fn (User $user): bool => $user->platformRoles()
            ->whereHas('permissions', fn ($query) => $query->where('key', 'platform.audit.view'))->exists());
        ResetPassword::createUrlUsing(fn ($user, string $token): string => rtrim((string) config('app.frontend_url'), '/')
            .'/reset-password?token='.urlencode($token)
            .'&email='.urlencode($user->getEmailForPasswordReset()));
        VerifyEmail::createUrlUsing(fn ($user): string => URL::temporarySignedRoute(
            'api.verification.verify',
            now()->addMinutes(config('auth.verification.expire', 60)),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
        ));
    }
}
