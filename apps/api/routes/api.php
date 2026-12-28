<?php

use App\Domains\Security\MalwareScanner;
use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\MfaController;
use App\Http\Controllers\Api\V1\Invitations\InvitationController;
use App\Http\Controllers\Api\V1\Organisations\OrganisationController;
use App\Http\Controllers\Api\V1\Platform\PlatformAccessController;
use App\Http\Controllers\Api\V1\Platform\PlatformConsoleController;
use App\Http\Controllers\Api\V1\Platform\PlatformOrganisationController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    require __DIR__.'/operations.php';
    require __DIR__.'/inventory.php';
    require __DIR__.'/pricing.php';
    require __DIR__.'/quotations.php';
    require __DIR__.'/bookings.php';
    require __DIR__.'/payments.php';
    require __DIR__.'/crm.php';
    require __DIR__.'/intelligence.php';
    require __DIR__.'/websites.php';
    Route::get('/health', fn () => response()->json(['status' => 'ok']))->name('health');
    Route::get('/ready', function () {
        try {
            DB::select('select 1');
            Redis::connection()->ping();
            if (! app(MalwareScanner::class)->clean('Vanora dependency readiness probe.')) {
                return response()->json(['status' => 'unavailable'], 503);
            }
        } catch (Throwable) {
            return response()->json(['status' => 'unavailable'], 503);
        }

        return response()->json(['status' => 'ready']);
    })->middleware('throttle:60,1,readiness')->name('ready');

    Route::get('/auth/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1,email-verification'])
        ->name('api.verification.verify');

    Route::post('/invitations/accept', [InvitationController::class, 'accept'])
        ->middleware(['auth:sanctum', 'account.active', 'verified', 'throttle:10,1,invitation-accept']);

    Route::prefix('platform')->middleware(['auth:sanctum', 'account.active', 'verified', 'platform.mfa'])->group(function (): void {
        Route::post('/users/{user}/roles', [PlatformAccessController::class, 'assign']);
        Route::delete('/users/{user}/roles/{role}', [PlatformAccessController::class, 'revoke']);
        Route::post('/users/{user}/reactivate', [PlatformAccessController::class, 'reactivate']);
        Route::post('/users/{user}/suspend', [PlatformAccessController::class, 'suspend']);
        Route::get('/audit-events', [AuditController::class, 'platform']);
        Route::get('/organisations', [PlatformOrganisationController::class, 'index']);
        Route::get('/organisations/{organisation}', [PlatformOrganisationController::class, 'show']);
        Route::get('/organisations/{organisation}/memberships', [PlatformConsoleController::class, 'memberships']);
        Route::get('/overview', [PlatformConsoleController::class, 'overview']);
        Route::get('/users', [PlatformConsoleController::class, 'users']);
        Route::get('/bookings', [PlatformConsoleController::class, 'bookings']);
        Route::get('/websites', [PlatformConsoleController::class, 'websites']);
        Route::get('/system', [PlatformConsoleController::class, 'system']);
        Route::post('/organisations/{organisation}/review', [PlatformOrganisationController::class, 'review']);
        Route::post('/organisations/{organisation}/request-information', [PlatformOrganisationController::class, 'requestInformation']);
        Route::post('/organisations/{organisation}/approve', [PlatformOrganisationController::class, 'approve']);
        Route::post('/organisations/{organisation}/reject', [PlatformOrganisationController::class, 'reject']);
        Route::post('/organisations/{organisation}/suspend', [PlatformOrganisationController::class, 'suspend']);
        Route::post('/organisations/{organisation}/reactivate', [PlatformOrganisationController::class, 'reactivate']);
    });

    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1,registration')->name('register');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1,login')->name('login');
        Route::middleware(['auth:sanctum', 'account.active'])->prefix('/mfa')->group(function (): void {
            Route::get('/status', [MfaController::class, 'status']);
            Route::post('/setup', [MfaController::class, 'setup'])->middleware('throttle:5,1,mfa-setup');
            Route::post('/confirm', [MfaController::class, 'confirm'])->middleware('throttle:5,1,mfa-confirm');
            Route::post('/challenge', [MfaController::class, 'challenge'])->middleware('throttle:5,1,mfa-challenge');
            Route::post('/recovery-codes', [MfaController::class, 'regenerateRecoveryCodes'])->middleware('throttle:3,1,mfa-recovery');
            Route::delete('/', [MfaController::class, 'disable'])->middleware('throttle:3,1,mfa-disable');
        });
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,1,password-recovery')->name('password.email');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1,password-reset')->name('password.reset');
        Route::middleware(['auth:sanctum'])->group(function (): void {
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        });
        Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
            Route::get('/me', [AuthController::class, 'me'])->name('me');
            Route::post('/change-password', [AuthController::class, 'changePassword'])->name('password.change');
            Route::post('/email/verification-notification', [AuthController::class, 'sendVerification'])->middleware('throttle:6,1,verification-resend')->name('verification.send');
        });
    });
    Route::middleware(['auth:sanctum', 'account.active', 'verified'])->group(function (): void {
        Route::get('/organisations', [OrganisationController::class, 'index']);
        Route::post('/organisations', [OrganisationController::class, 'store'])->middleware('throttle:10,1,organisation-registration');
        Route::prefix('/organisations/{organisation}')->middleware('tenant.organisation')->group(function (): void {
            Route::get('/', [OrganisationController::class, 'show']);
            Route::patch('/', [OrganisationController::class, 'update']);
            Route::post('/submit', [OrganisationController::class, 'submit']);
            Route::get('/members', [OrganisationController::class, 'members']);
            Route::get('/members/{membership}', [OrganisationController::class, 'showMember']);
            Route::patch('/members/{membership}', [OrganisationController::class, 'updateMember']);
            Route::post('/members/{membership}/suspend', [OrganisationController::class, 'suspendMember']);
            Route::post('/members/{membership}/reactivate', [OrganisationController::class, 'reactivateMember']);
            Route::delete('/members/{membership}', [OrganisationController::class, 'revokeMember']);
            Route::post('/members/leave', [OrganisationController::class, 'leave']);
            Route::post('/ownership/transfer', [OrganisationController::class, 'transferOwnership']);
            Route::get('/invitations', [InvitationController::class, 'index']);
            Route::post('/invitations', [InvitationController::class, 'store'])->middleware('throttle:10,1,invitation-create');
            Route::post('/invitations/{invitation}/resend', [InvitationController::class, 'resend'])->middleware('throttle:10,1,invitation-resend');
            Route::delete('/invitations/{invitation}', [InvitationController::class, 'revoke']);
            Route::get('/audit-events', [AuditController::class, 'organisation']);
        });
    });
});
