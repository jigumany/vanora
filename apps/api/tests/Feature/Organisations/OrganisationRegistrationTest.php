<?php

use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('creates a private organisation with an owner, audit record and outbox event atomically', function (): void {
    $this->seed(AccessControlSeeder::class);
    $user = User::factory()->create();
    $this->actingAs($user, 'web');

    $response = $this->postJson('/api/v1/organisations', [
        'name' => 'North Star Transport',
        'slug' => 'north-star-transport',
        'type' => 'transport_company',
    ]);

    $response->assertCreated()->assertJsonPath('data.verification_status', 'draft');
    $organisation = Organisation::query()->where('slug', 'north-star-transport')->firstOrFail();
    $membership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->firstOrFail();
    expect($membership->user_id)->toBe($user->getKey())
        ->and($membership->role()->value('key'))->toBe('organisation.owner');
    $this->assertDatabaseHas('audit_events', ['organisation_id' => $organisation->getKey(), 'action' => 'organisation.created']);
    $this->assertDatabaseHas('outbox_events', ['organisation_id' => $organisation->getKey(), 'event_type' => 'organisation.created.v1']);
});

it('includes the current membership permissions in the organisation list for workspace navigation', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $this->actingAs($owner, 'web');
    $this->postJson('/api/v1/organisations', [
        'name' => 'Workspace Navigation',
        'slug' => 'workspace-navigation',
        'type' => 'transport_company',
    ])->assertCreated();

    $response = $this->getJson('/api/v1/organisations')->assertOk();
    expect($response->json('data.0.my_permissions'))->toContain('organisation.profile.update');
});

it('prevents an organisation A owner from reading or mutating organisation B', function (): void {
    $this->seed(AccessControlSeeder::class);
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $this->actingAs($ownerA, 'web');
    $orgA = $this->postJson('/api/v1/organisations', [
        'name' => 'Tenant A',
        'slug' => 'tenant-a',
        'type' => 'independent_operator',
    ])->assertCreated();
    $organisationAId = $orgA->json('data.id');

    $this->app['auth']->forgetGuards();
    $this->actingAs($ownerB, 'web');
    $orgB = $this->postJson('/api/v1/organisations', [
        'name' => 'Tenant B',
        'slug' => 'tenant-b',
        'type' => 'transport_company',
    ])->assertCreated();
    $organisationBId = $orgB->json('data.id');
    $membershipB = OrganisationMembership::query()->where('organisation_id', Organisation::query()->where('public_id', $organisationBId)->value('id'))->firstOrFail();

    $this->app['auth']->forgetGuards();
    $this->actingAs($ownerA->refresh(), 'web');
    $this->getJson("/api/v1/organisations/$organisationBId")->assertNotFound();
    $this->patchJson("/api/v1/organisations/$organisationBId", [
        'name' => 'Hijacked Tenant',
        'slug' => 'hijacked-tenant',
        'type' => 'transport_company',
    ])->assertNotFound();
    $this->postJson("/api/v1/organisations/$organisationBId/submit")->assertNotFound();
    $this->getJson("/api/v1/organisations/$organisationAId/members/{$membershipB->public_id}")->assertNotFound();
    $this->patchJson("/api/v1/organisations/$organisationAId/members/{$membershipB->public_id}", ['role' => 'organisation.viewer'])->assertNotFound();
    $this->postJson("/api/v1/organisations/$organisationAId/members/{$membershipB->public_id}/suspend")->assertNotFound();
    $this->deleteJson("/api/v1/organisations/$organisationAId/members/{$membershipB->public_id}")->assertNotFound();

    expect(Organisation::query()->where('public_id', $organisationBId)->value('name'))->toBe('Tenant B');
});

it('blocks suspended users and revoked or suspended memberships from tenant routes', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $this->actingAs($owner, 'web');
    $response = $this->postJson('/api/v1/organisations', [
        'name' => 'Tenant Lifecycle',
        'slug' => 'tenant-lifecycle',
        'type' => 'transport_company',
    ])->assertCreated();
    $organisation = Organisation::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    $membership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->firstOrFail();

    foreach (['revoked', 'suspended'] as $membershipStatus) {
        $membership->forceFill(['status' => $membershipStatus])->save();
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner->refresh(), 'web');
        $this->getJson("/api/v1/organisations/{$organisation->public_id}")->assertNotFound();
        $membership->forceFill(['status' => 'active'])->save();
    }

    $owner->forceFill(['status' => 'suspended'])->save();
    $this->app['auth']->forgetGuards();
    $this->actingAs($owner->refresh(), 'web');
    $this->getJson('/api/v1/organisations')->assertForbidden();
});

it('authorizes profile edits by permission and commits the audit before and after values atomically', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $this->actingAs($owner, 'web');
    $created = $this->postJson('/api/v1/organisations', [
        'name' => 'Original Name',
        'slug' => 'original-name',
        'type' => 'transport_company',
    ])->assertCreated();
    $organisation = Organisation::query()->where('public_id', $created->json('data.id'))->firstOrFail();

    $this->patchJson("/api/v1/organisations/{$organisation->public_id}", [
        'name' => 'Updated Name',
        'slug' => 'updated-name',
        'type' => 'transport_company',
    ])->assertOk();

    $audit = DB::table('audit_events')->where('organisation_id', $organisation->getKey())->where('action', 'organisation.updated')->firstOrFail();
    expect(json_decode($audit->before, true)['name'])->toBe('Original Name')
        ->and(json_decode($audit->after, true)['name'])->toBe('Updated Name');

    $viewer = User::factory()->create();
    $viewerRoleId = DB::table('access_roles')->where('key', 'organisation.viewer')->value('id');
    OrganisationMembership::query()->create([
        'organisation_id' => $organisation->getKey(),
        'user_id' => $viewer->getKey(),
        'role_id' => $viewerRoleId,
        'status' => 'active',
        'joined_at' => now(),
    ]);
    $this->app['auth']->forgetGuards();
    $this->actingAs($viewer->refresh(), 'web');
    $this->patchJson("/api/v1/organisations/{$organisation->public_id}", [
        'name' => 'Unauthorized Edit',
        'slug' => 'unauthorized-edit',
        'type' => 'transport_company',
    ])->assertForbidden();
    expect($organisation->fresh()->name)->toBe('Updated Name');
});

it('supports a partial profile patch and rejects an empty patch', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $this->actingAs($owner, 'web');
    $created = $this->postJson('/api/v1/organisations', [
        'name' => 'Partial Update',
        'slug' => 'partial-update',
        'type' => 'transport_company',
    ])->assertCreated();
    $id = $created->json('data.id');

    $this->patchJson("/api/v1/organisations/$id", ['name' => 'Updated Name'])->assertOk();
    $this->patchJson("/api/v1/organisations/$id", [])->assertUnprocessable();
    expect(Organisation::query()->where('public_id', $id)->value('slug'))->toBe('partial-update');
});

it('applies role permission changes to the next request without cached privilege', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $this->actingAs($owner, 'web');
    $created = $this->postJson('/api/v1/organisations', ['name' => 'Immediate Permissions', 'slug' => 'immediate-permissions', 'type' => 'transport_company'])->assertCreated();
    $organisation = Organisation::query()->where('public_id', $created->json('data.id'))->firstOrFail();
    $membership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->firstOrFail();
    $membership->forceFill(['role_id' => DB::table('access_roles')->where('key', 'organisation.viewer')->value('id')])->save();

    $this->patchJson("/api/v1/organisations/{$organisation->public_id}", ['name' => 'Must Be Denied'])->assertForbidden();
    $membership->forceFill(['role_id' => DB::table('access_roles')->where('key', 'organisation.owner')->value('id')])->save();
    $this->patchJson("/api/v1/organisations/{$organisation->public_id}", ['name' => 'Allowed Immediately'])->assertOk();
});

it('submits an organisation for verification with an audit transition and rejects a duplicate submission', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $this->actingAs($owner, 'web');
    $created = $this->postJson('/api/v1/organisations', [
        'name' => 'Submission Test',
        'slug' => 'submission-test',
        'type' => 'transport_company',
    ])->assertCreated();
    $id = $created->json('data.id');

    $this->postJson("/api/v1/organisations/$id/submit")->assertOk()->assertJsonPath('status', 'submitted');
    $this->postJson("/api/v1/organisations/$id/submit")->assertConflict();
    $organisation = Organisation::query()->where('public_id', $id)->firstOrFail();
    $audit = DB::table('audit_events')->where('organisation_id', $organisation->getKey())->where('action', 'organisation.submitted')->firstOrFail();
    expect(json_decode($audit->before, true)['verification_status'])->toBe('draft')
        ->and(json_decode($audit->after, true)['verification_status'])->toBe('submitted');
});

it('manages memberships within the current organisation and prevents a second tenant identifier from resolving', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $this->actingAs($owner, 'web');
    $created = $this->postJson('/api/v1/organisations', ['name' => 'Members', 'slug' => 'members-test', 'type' => 'transport_company'])->assertCreated();
    $organisationId = $created->json('data.id');
    $organisation = Organisation::query()->where('public_id', $organisationId)->firstOrFail();
    $driver = User::factory()->create();
    $roleId = DB::table('access_roles')->where('key', 'organisation.driver')->value('id');
    $driverMembership = OrganisationMembership::query()->create([
        'organisation_id' => $organisation->getKey(), 'user_id' => $driver->getKey(), 'role_id' => $roleId,
        'status' => 'active', 'joined_at' => now(),
    ]);

    $this->getJson("/api/v1/organisations/$organisationId/members")->assertOk()->assertJsonCount(2, 'data');
    $this->patchJson("/api/v1/organisations/$organisationId/members/{$driverMembership->public_id}", ['role' => 'organisation.viewer'])
        ->assertOk()->assertJsonPath('data.role', 'organisation.viewer');
    $this->postJson("/api/v1/organisations/$organisationId/members/{$driverMembership->public_id}/suspend")->assertOk();

    $this->app['auth']->forgetGuards();
    $this->actingAs($driver->refresh(), 'web');
    $this->getJson("/api/v1/organisations/$organisationId")->assertNotFound();

    $this->app['auth']->forgetGuards();
    $this->actingAs($owner->refresh(), 'web');
    $this->postJson("/api/v1/organisations/$organisationId/members/{$driverMembership->public_id}/reactivate")->assertOk();
    $this->deleteJson("/api/v1/organisations/$organisationId/members/{$driverMembership->public_id}")->assertNoContent();
    $this->getJson("/api/v1/organisations/$organisationId/members/{$driverMembership->public_id}")
        ->assertOk()->assertJsonPath('data.status', 'revoked');
});

it('protects the last active owner and transfers ownership to an eligible verified member', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $this->actingAs($owner, 'web');
    $created = $this->postJson('/api/v1/organisations', ['name' => 'Owner Rules', 'slug' => 'owner-rules', 'type' => 'transport_company'])->assertCreated();
    $organisationId = $created->json('data.id');
    $organisation = Organisation::query()->where('public_id', $organisationId)->firstOrFail();
    $ownerMembership = OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->firstOrFail();

    $this->postJson("/api/v1/organisations/$organisationId/members/{$ownerMembership->public_id}/suspend")->assertUnprocessable();
    $this->patchJson("/api/v1/organisations/$organisationId/members/{$ownerMembership->public_id}", ['role' => 'organisation.viewer'])->assertUnprocessable();
    $this->postJson("/api/v1/organisations/$organisationId/members/leave")->assertUnprocessable();

    $newOwner = User::factory()->create();
    $memberRoleId = DB::table('access_roles')->where('key', 'organisation.viewer')->value('id');
    $newOwnerMembership = OrganisationMembership::query()->create([
        'organisation_id' => $organisation->getKey(), 'user_id' => $newOwner->getKey(), 'role_id' => $memberRoleId,
        'status' => 'active', 'joined_at' => now(),
    ]);
    $this->postJson("/api/v1/organisations/$organisationId/ownership/transfer", ['membership_id' => $newOwnerMembership->public_id])
        ->assertOk()->assertJsonPath('data.role', 'organisation.owner');
    expect($ownerMembership->fresh()->role()->value('key'))->toBe('organisation.administrator')
        ->and($newOwnerMembership->fresh()->role()->value('key'))->toBe('organisation.owner');
    $this->assertDatabaseHas('audit_events', ['organisation_id' => $organisation->getKey(), 'action' => 'organisation.ownership.transferred']);
});

it('scopes audit listing to the current organisation and makes audit rows append-only', function (): void {
    $this->seed(AccessControlSeeder::class);
    $ownerA = User::factory()->create();
    $this->actingAs($ownerA, 'web');
    $orgAResponse = $this->postJson('/api/v1/organisations', ['name' => 'Audit A', 'slug' => 'audit-a', 'type' => 'transport_company'])->assertCreated();
    $orgAId = $orgAResponse->json('data.id');
    $orgA = Organisation::query()->where('public_id', $orgAId)->firstOrFail();

    $this->app['auth']->forgetGuards();
    $ownerB = User::factory()->create();
    $this->actingAs($ownerB, 'web');
    $orgBResponse = $this->postJson('/api/v1/organisations', ['name' => 'Audit B', 'slug' => 'audit-b', 'type' => 'transport_company'])->assertCreated();
    $orgBId = $orgBResponse->json('data.id');

    $this->app['auth']->forgetGuards();
    $this->actingAs($ownerA->refresh(), 'web');
    $events = $this->getJson("/api/v1/organisations/$orgAId/audit-events")->assertOk();
    expect($events->json('data'))->not->toBeEmpty();
    $this->getJson("/api/v1/organisations/$orgBId/audit-events")->assertNotFound();

    $event = DB::table('audit_events')->where('organisation_id', $orgA->getKey())->firstOrFail();
    expect(fn () => DB::table('audit_events')->where('id', $event->id)->update(['action' => 'tampered']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('audit_events')->where('id', $event->id)->delete())->toThrow(QueryException::class);
});
