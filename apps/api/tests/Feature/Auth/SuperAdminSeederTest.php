<?php

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\Hash;

it('creates one verified local super administrator without replacing a later password', function (): void {
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.super_admin.name', 'Vanora Local Admin');
    config()->set('vanora.super_admin.email', 'Admin@Vanora.Test');
    config()->set('vanora.super_admin.password', 'first-development-password-strong');
    $this->seed(SuperAdminSeeder::class);
    $user = User::query()->where('email', 'admin@vanora.test')->firstOrFail();
    $originalHash = $user->password;

    config()->set('vanora.super_admin.password', 'second-development-password-strong');
    $this->seed(SuperAdminSeeder::class);

    expect($user->fresh()->password)->toBe($originalHash)
        ->and($user->fresh()->email_verified_at)->not->toBeNull()
        ->and($user->platformRoles()->where('key', 'platform.super_administrator')->count())->toBe(1)
        ->and(Hash::check('first-development-password-strong', $user->fresh()->password))->toBeTrue();
    $this->assertDatabaseCount('audit_events', 1);
});

it('requires a .test identity and a strong local-only password', function (): void {
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.super_admin.name', 'Vanora Local Admin');
    config()->set('vanora.super_admin.email', 'admin@example.com');
    config()->set('vanora.super_admin.password', 'short');

    expect(fn () => $this->seed(SuperAdminSeeder::class))->toThrow(RuntimeException::class);
    $this->assertDatabaseMissing('users', ['email' => 'admin@example.com']);
});

it('refuses development super admin seeding in production', function (): void {
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.super_admin.name', 'Vanora Local Admin');
    config()->set('vanora.super_admin.email', 'admin@vanora.test');
    config()->set('vanora.super_admin.password', 'development-password-strong-enough');
    $this->app['env'] = 'production';

    expect(fn () => $this->seed(SuperAdminSeeder::class))->toThrow(RuntimeException::class);
    $this->assertDatabaseMissing('users', ['email' => 'admin@vanora.test']);
});
