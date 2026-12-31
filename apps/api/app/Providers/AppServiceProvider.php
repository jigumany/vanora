<?php

namespace App\Providers;

use App\Domains\Geography\MapboxPostcodeGeocoder;
use App\Domains\Geography\PostcodeGeocoder;
use App\Domains\Intelligence\Contracts\InventoryVisionProvider;
use App\Domains\Intelligence\Providers\FakeInventoryVisionProvider;
use App\Domains\Intelligence\Providers\OpenAiInventoryVisionProvider;
use App\Domains\Routing\ConfiguredFixtureRoutingProvider;
use App\Domains\Routing\MapboxRoutingProvider;
use App\Domains\Routing\RoutingProvider;
use App\Domains\Routing\UnconfiguredRoutingProvider;
use App\Domains\Security\ClamAvScanner;
use App\Domains\Security\MalwareScanner;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Policies\QuoteRequestPolicy;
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
        $this->app->bind(PostcodeGeocoder::class, MapboxPostcodeGeocoder::class);
        $this->app->bind(RoutingProvider::class, fn (): RoutingProvider => match (config('routing.provider')) {
            'mapbox' => new MapboxRoutingProvider,
            'fixture' => app()->environment('production')
                ? new UnconfiguredRoutingProvider
                : new ConfiguredFixtureRoutingProvider(is_array(config('routing.fixtures')) ? config('routing.fixtures') : []),
            default => new UnconfiguredRoutingProvider,
        });
        $this->app->bind(MalwareScanner::class, ClamAvScanner::class);
        $this->app->bind(InventoryVisionProvider::class, fn (): InventoryVisionProvider => match (config('intelligence.provider')) {
            'openai' => new OpenAiInventoryVisionProvider,
            'fake' => app()->environment('production')
                ? throw new \LogicException('The deterministic inventory provider cannot run in production.')
                : new FakeInventoryVisionProvider,
            default => throw new \LogicException('An unsupported inventory recognition provider is configured.'),
        });
        // Authentication is exposed only through the versioned, guarded API.
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Links sent by the API must use its configured public origin. Requests
        // can arrive through the internal Docker hostname (for example nginx).
        $applicationUrl = (string) config('app.url');
        URL::forceRootUrl($applicationUrl);
        URL::forceScheme(parse_url($applicationUrl, PHP_URL_SCHEME) ?: 'http');
        Gate::define('platform.access.manage', fn (User $user): bool => $user->platformRoles()->where('key', 'platform.super_administrator')->exists());
        Gate::define('viewInventory', fn (User $user): bool => $user->platformRoles()->whereHas('permissions', fn ($q) => $q->where('key', 'platform.inventory.view'))->exists());
        Gate::define('manageInventory', fn (User $user): bool => $user->platformRoles()->whereHas('permissions', fn ($q) => $q->where('key', 'platform.inventory.manage'))->exists());
        Gate::policy(QuoteRequest::class, QuoteRequestPolicy::class);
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
