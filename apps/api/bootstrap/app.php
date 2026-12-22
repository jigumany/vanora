<?php

use App\Domains\Reservations\ReservationConflict;
use App\Http\Middleware\AllowPublishedWebsiteStatefulDomain;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\RequestCorrelationId;
use App\Http\Middleware\RequirePlatformMfa;
use App\Http\Middleware\ResolveOrganisationContext;
use App\Http\Middleware\SecurityResponseHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AllowPublishedWebsiteStatefulDomain::class);
        $middleware->append(RequestCorrelationId::class);
        $middleware->append(SecurityResponseHeaders::class);
        $middleware->statefulApi();
        $middleware->alias([
            'tenant.organisation' => ResolveOrganisationContext::class,
            'account.active' => EnsureActiveUser::class,
            'platform.mfa' => RequirePlatformMfa::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (ReservationConflict $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'One or more resources are already reserved for this interval.'], 409);
            }

            return null;
        });
    })->create();
