<?php

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

it('does not expose vendor authentication routes outside the guarded versioned API', function (): void {
    $routes = Route::getRoutes();

    foreach (['login.store', 'register.store', 'password.update', 'user-password.update', 'two-factor.disable', 'passkey.login'] as $name) {
        expect($routes->getByName($name))->toBeNull();
    }

    expect($routes->getByName('auth.login'))->not->toBeNull();
    expect($routes->getByName('auth.password.reset'))->not->toBeNull();
    expect($routes->getByName('sanctum.csrf-cookie'))->not->toBeNull();
});

it('registers a user, normalises the email and sends verification instructions', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    Notification::fake();
    $token = 'browser-test-csrf-token';
    $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', $token);

    $response = $this->withHeader('Origin', 'http://localhost:3000')->postJson('/api/v1/auth/register', [
        'first_name' => 'Alex',
        'last_name' => 'Driver',
        'email' => ' Alex.Driver@Example.test ',
        'password' => 'correct horse battery staple',
        'password_confirmation' => 'correct horse battery staple',
    ]);

    $response->assertCreated()->assertJsonPath('data.email', 'alex.driver@example.test');
    $this->assertDatabaseHas('users', ['email' => 'alex.driver@example.test', 'status' => UserStatus::Active->value]);
    Notification::assertSentTo(User::query()->where('email', 'alex.driver@example.test')->firstOrFail(), VerifyEmail::class);
});

it('builds verification links from the configured public API origin behind the internal proxy host', function (): void {
    Notification::fake();
    $this->withServerVariables(['HTTP_HOST' => 'nginx'])->postJson('/api/v1/auth/register', [
        'first_name' => 'Proxy', 'last_name' => 'Host', 'email' => 'proxy-host@example.test',
        'password' => 'correct horse battery staple', 'password_confirmation' => 'correct horse battery staple',
    ])->assertCreated();

    $user = User::query()->where('email', 'proxy-host@example.test')->firstOrFail();
    Notification::assertSentTo($user, VerifyEmail::class, fn (VerifyEmail $notification): bool => str_starts_with(
        $notification->toMail($user)->actionUrl,
        rtrim((string) config('app.url'), '/').'/api/v1/auth/email/verify/',
    ));
});

it('rejects duplicate normalized email addresses', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $token = 'browser-test-csrf-token';
    $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', $token);
    User::factory()->create(['email' => 'member@example.test']);

    $this->withHeader('Origin', 'http://localhost:3000')->postJson('/api/v1/auth/register', [
        'first_name' => 'Member',
        'last_name' => 'User',
        'email' => ' MEMBER@example.test ',
        'password' => 'correct horse battery staple',
        'password_confirmation' => 'correct horse battery staple',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('rejects database updates that attempt to change a public user identifier', function (): void {
    $user = User::factory()->create();

    expect(fn () => DB::table('users')->where('id', $user->getKey())->update(['public_id' => (string) Str::ulid()]))
        ->toThrow(QueryException::class);
});

it('rejects an unsafe browser-origin request without a CSRF token', function (): void {
    // Exercise native CSRF validation instead of Laravel's unit-test bypass.
    $this->app['env'] = 'local';
    $this->withoutMiddleware(ThrottleRequests::class);

    $this->withHeader('Origin', 'http://localhost:3000')->postJson('/api/v1/auth/register', [
        'first_name' => 'Casey',
        'last_name' => 'Test',
        'email' => 'csrf@example.test',
        'password' => 'correct horse battery staple',
        'password_confirmation' => 'correct horse battery staple',
    ])->assertStatus(419);
});

it('rate limits repeated failed browser login attempts', function (): void {
    $csrf = 'rate-limit-browser-csrf';
    $this->withSession(['_token' => $csrf])->withHeader('X-CSRF-TOKEN', $csrf)->withHeader('Origin', 'http://localhost:3000');

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->postJson('/api/v1/auth/login', ['email' => 'missing-account@example.test', 'password' => 'incorrect password'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'missing-account@example.test', 'password' => 'incorrect password'])->assertStatus(429);
});

it('authenticates active accounts and rejects suspended accounts', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $token = 'browser-test-csrf-token';
    $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', $token);
    $user = User::factory()->create(['email' => 'login@example.test', 'password' => 'correct horse battery staple']);

    $this->withHeader('Origin', 'http://localhost:3000')->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct horse battery staple'])
        ->assertOk()->assertJsonPath('data.id', $user->public_id);

    auth()->logout();
    $user->forceFill(['status' => UserStatus::Suspended])->save();
    $nextToken = 'browser-test-csrf-token-2';
    $this->withSession(['_token' => $nextToken])->withHeader('X-CSRF-TOKEN', $nextToken);
    $this->withHeader('Origin', 'http://untrusted.example')->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct horse battery staple'])
        ->assertUnprocessable();
});

it('verifies email through a time-limited signed link without a logged-in session', function (): void {
    $user = User::factory()->unverified()->create(['email' => 'verify@example.test']);
    $url = URL::temporarySignedRoute(
        'api.verification.verify',
        now()->addMinutes(60),
        ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
    );

    $this->get($url)->assertRedirect('http://localhost:3000/app?email_verified=1');
    $this->assertNotNull($user->fresh()->email_verified_at);
});

it('sends a reset link to the first-party reset screen', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    Notification::fake();
    $user = User::factory()->create(['email' => 'reset@example.test']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => ' RESET@example.test '])->assertOk();

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        return str_starts_with($notification->toMail($user)->actionUrl, 'http://localhost:3000/reset-password?token=');
    });
});

it('resets a password once and normalises the recovery email', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    Notification::fake();
    $user = User::factory()->create(['email' => 'reset-once@example.test', 'password' => 'old correct horse battery staple']);
    $user->createToken('before-reset');
    config()->set('session.driver', 'database');
    DB::table('sessions')->insert(['id' => 'before-password-reset', 'user_id' => $user->getKey(), 'payload' => '', 'last_activity' => now()->timestamp]);
    $this->postJson('/api/v1/auth/forgot-password', ['email' => ' RESET-ONCE@example.test '])->assertOk();
    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });
    expect($token)->toBeString();

    $payload = [
        'token' => $token,
        'email' => ' RESET-ONCE@example.test ',
        'password' => 'new secure password for reset',
        'password_confirmation' => 'new secure password for reset',
    ];
    $this->postJson('/api/v1/auth/reset-password', $payload)->assertOk();
    expect(Hash::check($payload['password'], $user->fresh()->password))->toBeTrue();
    $this->assertDatabaseMissing('sessions', ['id' => 'before-password-reset']);
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->getKey()]);
    $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable();
});

it('changes a password and keeps the current browser session authenticated', function (): void {
    $user = User::factory()->create(['password' => 'old correct horse battery staple']);
    $user->createToken('before-password-change');
    config()->set('session.driver', 'database');
    DB::table('sessions')->insert(['id' => 'before-password-change', 'user_id' => $user->getKey(), 'payload' => '', 'last_activity' => now()->timestamp]);
    $token = 'password-change-csrf-token';
    $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', $token)->withHeader('Origin', 'http://localhost:3000');
    $this->actingAs($user, 'web');

    $this->postJson('/api/v1/auth/change-password', [
        'current_password' => 'old correct horse battery staple',
        'password' => 'new correct horse battery staple',
        'password_confirmation' => 'new correct horse battery staple',
    ])->assertOk();

    $this->assertAuthenticatedAs($user->refresh(), 'web');
    $this->assertDatabaseMissing('sessions', ['id' => 'before-password-change']);
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->getKey()]);
});

it('blocks suspended accounts on authenticated actions but still allows logout', function (): void {
    // Keep native CSRF validation active after the session is invalidated.
    $this->app['env'] = 'local';
    $user = User::factory()->create(['status' => UserStatus::Suspended]);
    $csrf = 'suspended-user-csrf-token';
    $this->withSession(['_token' => $csrf])->withHeader('X-CSRF-TOKEN', $csrf)->withHeader('Origin', 'http://localhost:3000');
    $this->actingAs($user, 'web');
    $user->createToken('suspended-account');
    config()->set('session.driver', 'database');
    DB::table('sessions')->insert(['id' => 'suspended-account-session', 'user_id' => $user->getKey(), 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->getJson('/api/v1/auth/me')->assertForbidden();
    $this->assertDatabaseMissing('sessions', ['id' => 'suspended-account-session']);
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->getKey()]);
    $this->postJson('/api/v1/auth/change-password', [
        'current_password' => 'correct horse battery staple',
        'password' => 'new correct horse battery staple',
        'password_confirmation' => 'new correct horse battery staple',
    ])->assertStatus(419);
    $this->app['auth']->forgetGuards();
    $logoutCsrf = 'suspended-user-logout-csrf';
    $this->withSession(['_token' => $logoutCsrf])->withHeader('X-CSRF-TOKEN', $logoutCsrf)->withHeader('Origin', 'http://localhost:3000');
    $this->actingAs($user->refresh(), 'web');
    $this->postJson('/api/v1/auth/logout')->assertNoContent();
});

it('keeps registration and login throttle budgets separate while enforcing login limits', function (): void {
    Notification::fake();
    $token = 'separate-throttle-csrf';
    $this->withSession(['_token' => $token])->withHeaders([
        'Origin' => 'http://localhost:3000',
        'X-CSRF-TOKEN' => $token,
    ]);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'unknown-throttle@example.test',
            'password' => 'Incorrect browser password!',
        ])->assertUnprocessable();
    }
    $this->postJson('/api/v1/auth/login', [
        'email' => 'unknown-throttle@example.test',
        'password' => 'Incorrect browser password!',
    ])->assertTooManyRequests();

    $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Throttle',
        'last_name' => 'Isolation',
        'email' => 'throttle-'.Str::ulid().'@example.test',
        'password' => 'Correct browser password!',
        'password_confirmation' => 'Correct browser password!',
    ])->assertCreated();
});
