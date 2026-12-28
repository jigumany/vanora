<?php

use App\Models\AccessRole;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    $this->disableTestMfaSessionSynthesis();
    config()->set('mfa.enforcement_enabled', true);
});

function mfaPlatformUser(): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'password' => 'mfa-test-password']);
    $user->platformRoles()->attach(AccessRole::query()->where('key', 'platform.super_administrator')->value('id'));

    return $user;
}

it('requires verified MFA enrollment and a fresh session challenge before platform access', function (): void {
    $this->seed(AccessControlSeeder::class);
    $user = mfaPlatformUser();
    $this->actingAs($user, 'web');

    $this->getJson('/api/v1/platform/organisations')->assertForbidden();
    $this->getJson('/api/v1/auth/mfa/status')->assertOk()->assertJsonPath('required', true)->assertJsonPath('enrolled', false);

    $setup = $this->postJson('/api/v1/auth/mfa/setup')->assertOk();
    expect($setup->json('secret'))->toBeString()->and($setup->json('qr_code'))->toStartWith('data:image/svg+xml;base64,');
    $secret = $setup->json('secret');
    $plainSecret = $secret;
    $otp = app(Google2FA::class)->getCurrentOtp($secret);
    $beforeSession = session()->getId();
    $confirmed = $this->postJson('/api/v1/auth/mfa/confirm', ['current_password' => 'mfa-test-password', 'code' => $otp])->assertOk();

    expect($confirmed->json('recovery_codes'))->toHaveCount(10)
        ->and($confirmed->json('recovery_codes.0'))->toHaveLength(32)
        ->and(session()->getId())->not->toBe($beforeSession)
        ->and(session()->get('mfa.user_id'))->toBe($user->getKey())
        ->and(DB::table('users')->where('id', $user->getKey())->value('two_factor_secret'))->not->toBe($plainSecret);
    $this->actingAs($user->fresh(), 'web');
    $this->getJson('/api/v1/auth/mfa/status')->assertOk()->assertJsonPath('verified_for_session', true);
    $this->getJson('/api/v1/platform/organisations')->assertOk();

    $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $otp])->assertUnprocessable();
});

it('allows the explicit local testing bypass without changing the default MFA checks', function (): void {
    $this->seed(AccessControlSeeder::class);
    $user = mfaPlatformUser();
    $this->actingAs($user, 'web');

    config()->set('mfa.enforcement_enabled', false);
    $this->getJson('/api/v1/platform/organisations')->assertOk();

    config()->set('mfa.enforcement_enabled', true);
    $this->getJson('/api/v1/platform/organisations')->assertForbidden();
});

it('requires an organisation owner to enroll MFA before the new privileged role can be used', function (): void {
    $this->seed(AccessControlSeeder::class);
    $user = User::factory()->create(['email_verified_at' => now(), 'password' => 'mfa-test-password']);
    $this->actingAs($user, 'web');
    $organisation = $this->postJson('/api/v1/organisations', [
        'name' => 'MFA Owner Tenant', 'slug' => 'mfa-owner-tenant', 'type' => 'transport_company',
    ])->assertCreated()->json('data.id');

    $this->getJson("/api/v1/organisations/$organisation")->assertForbidden();
    $this->getJson('/api/v1/auth/mfa/status')->assertOk()->assertJsonPath('required', true)->assertJsonPath('platform_admin', false);
    $setup = $this->postJson('/api/v1/auth/mfa/setup')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $code = app(Google2FA::class)->getCurrentOtp($setup->json('secret'));
    $this->postJson('/api/v1/auth/mfa/confirm', ['current_password' => 'mfa-test-password', 'code' => $code])->assertOk();
    $this->actingAs($user->fresh(), 'web');
    $this->getJson("/api/v1/organisations/$organisation")->assertOk();
});

it('consumes recovery codes once and invalidates them when recovery codes are rotated', function (): void {
    $this->seed(AccessControlSeeder::class);
    $user = mfaPlatformUser();
    $user->forceFill([
        'two_factor_secret' => app(Google2FA::class)->generateSecretKey(),
        'two_factor_confirmed_at' => now(),
        'two_factor_recovery_codes' => ['0123456789ABCDEF0123456789ABCDEF'],
    ])->save();
    $this->actingAs($user, 'web');

    $this->postJson('/api/v1/auth/mfa/challenge', ['code' => '0123456789ABCDEF0123456789ABCDEF'])->assertOk();
    $this->assertDatabaseMissing('users', ['id' => $user->getKey(), 'two_factor_recovery_codes' => '0123456789ABCDEF0123456789ABCDEF']);
    $this->postJson('/api/v1/auth/mfa/challenge', ['code' => '0123456789ABCDEF0123456789ABCDEF'])->assertUnprocessable();

    $previousVersion = (int) $user->fresh()->two_factor_version;
    $codes = $this->postJson('/api/v1/auth/mfa/recovery-codes', ['current_password' => 'mfa-test-password'])->assertOk()->json('recovery_codes');
    expect($codes)->toHaveCount(10)->and((int) $user->fresh()->two_factor_version)->toBe($previousVersion + 1);
    $this->getJson('/api/v1/platform/organisations')->assertOk();
});

it('accepts a valid authenticator code copied with surrounding whitespace', function (): void {
    $this->seed(AccessControlSeeder::class);
    $user = mfaPlatformUser();
    $secret = app(Google2FA::class)->generateSecretKey();
    $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user, 'web');
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    $this->postJson('/api/v1/auth/mfa/challenge', ['code' => " \n{$code}\t"])->assertOk();

    $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $code])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code' => 'This authenticator code has already been used. Wait for the next code and try again.']);
});

it('accepts a neighbouring TOTP time window while still rejecting replay', function (): void {
    $this->seed(AccessControlSeeder::class);
    $user = mfaPlatformUser();
    $secret = app(Google2FA::class)->generateSecretKey();
    $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user, 'web');

    // Authenticator apps can be one 30-second step ahead or behind the server clock.
    $code = app(Google2FA::class)->oathTotp($secret, app(Google2FA::class)->getTimestamp() - 1);
    $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $code])->assertOk();
    $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $code])->assertUnprocessable();
});

it('does not allow MFA disablement while the user is privileged', function (): void {
    $this->seed(AccessControlSeeder::class);
    $user = mfaPlatformUser();
    $secret = app(Google2FA::class)->generateSecretKey();
    $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user, 'web');
    $this->postJson('/api/v1/auth/mfa/challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertOk();

    $this->deleteJson('/api/v1/auth/mfa', ['current_password' => 'mfa-test-password', 'code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertForbidden();
    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
});
