<?php

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

it('creates one verified local super administrator without replacing a later password', function (): void {
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.super_admin.name', 'Vanora Local Admin');
    $email = 'admin-'.Str::lower(Str::random(12)).'@vanora.test';
    config()->set('vanora.super_admin.email', $email);
    config()->set('vanora.super_admin.password', 'first-development-password-strong');
    $this->seed(SuperAdminSeeder::class);
    $user = User::query()->where('email', $email)->firstOrFail();
    $originalHash = $user->password;

    config()->set('vanora.super_admin.password', 'second-development-password-strong');
    $eventsBeforeRepeat = DB::table('audit_events')->where('action', 'platform.super_admin.provisioned')->where('subject_type', User::class)->where('subject_id', $user->public_id)->count();
    $this->seed(SuperAdminSeeder::class);
    $eventsAfterRepeat = DB::table('audit_events')->where('action', 'platform.super_admin.provisioned')->where('subject_type', User::class)->where('subject_id', $user->public_id)->count();

    expect($user->fresh()->password)->toBe($originalHash)
        ->and($user->fresh()->email_verified_at)->not->toBeNull()
        ->and($user->platformRoles()->where('key', 'platform.super_administrator')->count())->toBe(1)
        ->and(Hash::check('first-development-password-strong', $user->fresh()->password))->toBeTrue();
    expect($eventsBeforeRepeat)->toBe(1)->and($eventsAfterRepeat)->toBe($eventsBeforeRepeat);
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
