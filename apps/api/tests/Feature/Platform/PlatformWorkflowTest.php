<?php

use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

it('isolates platform roles and records authorised review and operational transitions', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $this->actingAs($owner, 'web');
    $created = $this->postJson('/api/v1/organisations', ['name' => 'Platform Review', 'slug' => 'platform-review', 'type' => 'transport_company'])->assertCreated();
    $publicId = $created->json('data.id');
    $this->postJson("/api/v1/organisations/$publicId/submit")->assertOk();

    config()->set('vanora.allow_unverified_platform_access_in_nonproduction', true);
    $this->getJson('/api/v1/platform/organisations')->assertForbidden();
    $this->getJson('/api/v1/platform/audit-events')->assertForbidden();

    $platformUser = User::factory()->create();
    $roleIds = AccessRole::query()->whereIn('key', ['platform.compliance_officer', 'platform.operations_administrator'])->pluck('id');
    $platformUser->platformRoles()->sync($roleIds);
    $this->app['auth']->forgetGuards();
    $this->actingAs($platformUser, 'web');

    $this->getJson('/api/v1/platform/organisations')->assertOk()->assertJsonFragment(['id' => $publicId]);
    $this->getJson('/api/v1/platform/audit-events')->assertOk();
    $this->postJson("/api/v1/platform/organisations/$publicId/review", ['reason' => ['invalid']])->assertUnprocessable();
    $this->postJson("/api/v1/platform/organisations/$publicId/review")->assertOk()->assertJsonPath('data.verification_status', 'under_review');
    $this->postJson("/api/v1/platform/organisations/$publicId/approve", ['reason' => str_repeat('x', 501)])->assertUnprocessable();
    $this->postJson("/api/v1/platform/organisations/$publicId/approve", ['reason' => 'Documents reviewed'])->assertOk()
        ->assertJsonPath('data.verification_status', 'approved');
    $this->postJson("/api/v1/platform/organisations/$publicId/approve", ['reason' => 'Repeated'])->assertUnprocessable();
    $this->postJson("/api/v1/platform/organisations/$publicId/suspend", ['reason' => 'Risk review'])->assertOk()
        ->assertJsonPath('data.status', 'suspended');
    $this->postJson("/api/v1/platform/organisations/$publicId/reactivate", ['reason' => 'Issue resolved'])->assertOk()
        ->assertJsonPath('data.status', 'active');
    $this->getJson("/api/v1/organisations/$publicId")->assertNotFound();

    $organisation = Organisation::query()->where('public_id', $publicId)->firstOrFail();
    expect(DB::table('audit_events')->where('organisation_id', $organisation->getKey())->where('action', 'organisation.verification.approved')->exists())->toBeTrue()
        ->and(DB::table('audit_events')->where('organisation_id', $organisation->getKey())->where('action', 'organisation.operational.suspended')->exists())->toBeTrue();
});

it('fails closed for platform access in production when the user has no confirmed MFA', function (): void {
    $this->disableTestMfaSessionSynthesis();
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.allow_unverified_platform_access_in_nonproduction', true);
    config()->set('mfa.enforcement_enabled', true);
    $this->app['env'] = 'production';
    $platformUser = User::factory()->create();
    $platformUser->platformRoles()->attach(AccessRole::query()->where('key', 'platform.super_administrator')->value('id'));
    $this->actingAs($platformUser, 'web');

    $this->getJson('/api/v1/platform/organisations')->assertForbidden();
});

it('keeps production platform access closed even with a legacy MFA enrollment timestamp', function (): void {
    $this->disableTestMfaSessionSynthesis();
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.allow_unverified_platform_access_in_nonproduction', true);
    config()->set('mfa.enforcement_enabled', true);
    $this->app['env'] = 'production';
    $platformUser = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $platformUser->platformRoles()->attach(AccessRole::query()->where('key', 'platform.super_administrator')->value('id'));
    $this->actingAs($platformUser, 'web');

    $this->getJson('/api/v1/platform/organisations')->assertForbidden();
});

it('allows a super administrator to audit platform role assignment changes', function (): void {
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.allow_unverified_platform_access_in_nonproduction', true);
    $superAdmin = User::factory()->create();
    $superAdmin->platformRoles()->attach(AccessRole::query()->where('key', 'platform.super_administrator')->value('id'));
    $target = User::factory()->create([
        'two_factor_secret' => app(Google2FA::class)->generateSecretKey(),
        'two_factor_confirmed_at' => now(),
        'two_factor_recovery_codes' => ['0123456789ABCDEF0123456789ABCDEF'],
    ]);
    $this->actingAs($superAdmin, 'web');

    $this->postJson("/api/v1/platform/users/{$target->public_id}/roles", ['role' => 'platform.customer_support'])->assertOk();
    $this->assertDatabaseHas('user_platform_roles', ['user_id' => $target->getKey(), 'assigned_by' => $superAdmin->getKey()]);
    $this->assertDatabaseHas('audit_events', ['action' => 'platform.role.assigned', 'actor_id' => $superAdmin->getKey()]);
    $this->deleteJson("/api/v1/platform/users/{$target->public_id}/roles/platform.customer_support")->assertOk();
    $this->assertDatabaseMissing('user_platform_roles', ['user_id' => $target->getKey()]);
});

it('records encrypted backup outcomes for the protected platform operations summary', function (): void {
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.allow_unverified_platform_access_in_nonproduction', true);
    $platformUser = User::factory()->create();
    $platformUser->platformRoles()->attach(AccessRole::query()->where('key', 'platform.super_administrator')->value('id'));
    $this->actingAs($platformUser, 'web');

    $system = $this->getJson('/api/v1/platform/system')->assertOk()
        ->assertJsonPath('data.backup_latest_status', 'never_run')
        ->assertJsonPath('data.routing_failures_30d', 0)
        ->assertJsonPath('data.failed_outbox_events', 0);
    expect($system->json('data.horizon'))->toBeString()
        ->and($system->json('data.scheduler'))->toBeString();
    expect(Artisan::call('backups:record-run', ['run_id' => '20261218T120000Z', 'status' => 'success']))->toBe(0);
    $success = $this->getJson('/api/v1/platform/system')->assertOk()->assertJsonPath('data.backup_latest_status', 'success');
    expect($success->json('data.backup_last_success_at'))->toBeString();
    expect(Artisan::call('backups:record-run', ['run_id' => '20261218T120100Z', 'status' => 'failed']))->toBe(0);
    $latest = $this->getJson('/api/v1/platform/system')->assertOk()->assertJsonPath('data.backup_latest_status', 'failed');
    expect($latest->json('data.backup_age_hours'))->toBeInt();
    $this->assertDatabaseHas('audit_events', ['action' => 'platform.backup.success']);
    $this->assertDatabaseHas('audit_events', ['action' => 'platform.backup.failed']);
});

it('prevents suspending the last usable owner and revokes sessions after safe suspension', function (): void {
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.allow_unverified_platform_access_in_nonproduction', true);
    config()->set('session.driver', 'database');
    $administrator = User::factory()->create();
    $administrator->platformRoles()->attach(AccessRole::query()->where('key', 'platform.super_administrator')->value('id'));
    $owner = User::factory()->create();
    $organisation = new Organisation;
    $organisation->forceFill(['name' => 'Suspension Guard', 'slug' => 'suspension-guard', 'type' => 'transport_company', 'created_by' => $owner->getKey()])->save();
    OrganisationMembership::query()->create([
        'organisation_id' => $organisation->getKey(), 'user_id' => $owner->getKey(),
        'role_id' => AccessRole::query()->where('key', 'organisation.owner')->value('id'), 'status' => 'active',
    ]);
    $this->actingAs($administrator, 'web');

    $this->postJson("/api/v1/platform/users/{$owner->public_id}/suspend", ['reason' => 'Investigation'])->assertUnprocessable();
    expect($owner->fresh()->getRawOriginal('status'))->toBe('active');

    $secondOwner = User::factory()->create();
    OrganisationMembership::query()->create([
        'organisation_id' => $organisation->getKey(), 'user_id' => $secondOwner->getKey(),
        'role_id' => AccessRole::query()->where('key', 'organisation.owner')->value('id'), 'status' => 'active',
    ]);
    $owner->createToken('revoked-on-suspension');
    DB::table('sessions')->insert(['id' => 'suspended-user-session', 'user_id' => $owner->getKey(), 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->postJson("/api/v1/platform/users/{$owner->public_id}/suspend", ['reason' => 'Investigation'])->assertOk();
    expect($owner->fresh()->getRawOriginal('status'))->toBe('suspended');
    $this->assertDatabaseMissing('sessions', ['id' => 'suspended-user-session']);
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $owner->getKey()]);
    $this->assertDatabaseHas('audit_events', ['action' => 'platform.user.suspended', 'actor_id' => $administrator->getKey(), 'reason' => 'Investigation']);
    expect($secondOwner->fresh()->getRawOriginal('status'))->toBe('active');
});

it('preserves an active owner for a suspended organisation that may later be reactivated', function (): void {
    $this->seed(AccessControlSeeder::class);
    config()->set('vanora.allow_unverified_platform_access_in_nonproduction', true);
    $administrator = User::factory()->create();
    $administrator->platformRoles()->attach(AccessRole::query()->where('key', 'platform.super_administrator')->value('id'));
    $owner = User::factory()->create();
    $organisation = new Organisation;
    $organisation->forceFill(['name' => 'Suspended Owner Guard', 'slug' => 'suspended-owner-guard', 'type' => 'transport_company', 'created_by' => $owner->getKey(), 'status' => 'suspended'])->save();
    OrganisationMembership::query()->create([
        'organisation_id' => $organisation->getKey(), 'user_id' => $owner->getKey(),
        'role_id' => AccessRole::query()->where('key', 'organisation.owner')->value('id'), 'status' => 'active',
    ]);
    $this->actingAs($administrator, 'web');

    $this->postJson("/api/v1/platform/users/{$owner->public_id}/suspend", ['reason' => 'Investigation'])->assertUnprocessable();
    expect($owner->fresh()->getRawOriginal('status'))->toBe('active');
});
