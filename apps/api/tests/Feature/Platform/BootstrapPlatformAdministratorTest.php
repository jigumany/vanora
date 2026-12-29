<?php

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
    $this->app->instance('env', 'production');
});

afterEach(function (): void {
    $this->app->instance('env', 'testing');
});

it('bootstraps once using verified enrollment and fresh MFA and records the approval', function (): void {
    $secret = app(Google2FA::class)->generateSecretKey();
    $user = User::factory()->create(['email_verified_at' => now(), 'status' => 'active',
        'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()]);
    $this->artisan('platform:bootstrap-admin', ['email' => $user->email, '--ticket' => 'LAUNCH-001'])
        ->expectsConfirmation("Provision the first platform administrator {$user->email} under LAUNCH-001?", 'yes')
        ->expectsQuestion('Current authenticator code', app(Google2FA::class)->getCurrentOtp($secret))
        ->assertSuccessful();
    expect($user->platformRoles()->where('key', 'platform.super_administrator')->exists())->toBeTrue()
        ->and($user->fresh()->two_factor_last_timestamp)->not->toBeNull()
        ->and(DB::table('audit_events')->where('action', 'platform.super_admin.initial_bootstrap')->count())->toBe(1);
    $this->artisan('platform:bootstrap-admin', ['email' => $user->email, '--ticket' => 'LAUNCH-002'])
        ->expectsConfirmation("Provision the first platform administrator {$user->email} under LAUNCH-002?", 'yes')
        ->expectsQuestion('Current authenticator code', '000000')->assertFailed();
    expect(DB::table('user_platform_roles')->count())->toBe(1);
});

it('rejects an account without confirmed MFA and creates no role assignment', function (): void {
    $user = User::factory()->create(['email_verified_at' => now(), 'status' => 'active']);
    $this->artisan('platform:bootstrap-admin', ['email' => $user->email, '--ticket' => 'LAUNCH-003'])
        ->expectsConfirmation("Provision the first platform administrator {$user->email} under LAUNCH-003?", 'yes')
        ->expectsQuestion('Current authenticator code', '000000')->assertFailed();
    expect(DB::table('user_platform_roles')->count())->toBe(0);
});
