<?php

use App\Domains\AccessControl\TenantContext;
use App\Domains\Outbox\DeliverOutboxEvent;
use App\Mail\OrganisationInvitationMail;
use App\Models\Organisation;
use App\Models\OrganisationInvitation;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

function createInvitationFixture(TestCase $test, string $slug = 'invite-org'): array
{
    $test->seed(AccessControlSeeder::class);
    $owner = User::factory()->create();
    $test->actingAs($owner, 'web');
    $created = $test->postJson('/api/v1/organisations', ['name' => 'Invitation Org', 'slug' => $slug, 'type' => 'transport_company'])->assertCreated();
    $organisation = Organisation::query()->where('public_id', $created->json('data.id'))->firstOrFail();

    return [$owner, $organisation, $created->json('data.id')];
}

it('creates an invitation with only a hash, delivers it through the outbox and accepts it once', function (): void {
    Mail::fake();
    [$owner, $organisation, $publicId] = createInvitationFixture($this, 'invite-outbox');
    $created = $this->postJson("/api/v1/organisations/$publicId/invitations", ['email' => ' New.Member@example.test ', 'role' => 'organisation.viewer'])
        ->assertCreated()->assertJsonMissingPath('data.token_hash');
    $invitation = OrganisationInvitation::query()->where('public_id', $created->json('data.id'))->firstOrFail();
    $event = DB::table('outbox_events')->where('event_type', 'organisation.invitation.created.v1')
        ->where('aggregate_id', $invitation->public_id)->firstOrFail();
    $payload = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
    $token = Crypt::decryptString($payload['encrypted_token']);
    expect($invitation->email)->toBe('new.member@example.test')
        ->and($invitation->token_hash)->toBe(hash('sha256', $token))
        ->and($event->payload)->not->toContain($token);

    DB::table('outbox_events')->where('id', $event->id)->update(['status' => 'processing', 'attempts' => 1, 'locked_at' => now()]);
    app(DeliverOutboxEvent::class)->handle($event->id, 1);
    Mail::assertSent(OrganisationInvitationMail::class, fn (OrganisationInvitationMail $mail): bool => str_contains($mail->invitationUrl, '#invitation_id='.$invitation->public_id.'&token='));
    expect(DB::table('outbox_events')->where('id', $event->id)->value('status'))->toBe('processed')
        ->and(DB::table('outbox_events')->where('id', $event->id)->value('payload'))->not->toContain('encrypted_token');
    app(DeliverOutboxEvent::class)->handle($event->id, 1);
    Mail::assertSent(OrganisationInvitationMail::class, 1);

    $recipient = User::factory()->create(['email' => 'new.member@example.test']);
    $this->app['auth']->forgetGuards();
    $this->actingAs($recipient, 'web');
    $this->postJson('/api/v1/invitations/accept', ['invitation_id' => $invitation->public_id, 'token' => $token])
        ->assertCreated()->assertJsonPath('data.role', 'organisation.viewer');
    $this->postJson('/api/v1/invitations/accept', ['invitation_id' => $invitation->public_id, 'token' => $token])->assertNotFound();
    $this->assertDatabaseHas('organisation_memberships', ['organisation_id' => $organisation->getKey(), 'user_id' => $recipient->getKey(), 'status' => 'active']);
});

it('processes events from separate tenants without retaining worker tenant context after success or failure', function (): void {
    Mail::fake();
    [$ownerA, , $organisationA] = createInvitationFixture($this, 'worker-tenant-a');
    $this->postJson("/api/v1/organisations/$organisationA/invitations", ['email' => 'worker-a@example.test', 'role' => 'organisation.viewer'])->assertCreated();
    [$ownerB, , $organisationB] = createInvitationFixture($this, 'worker-tenant-b');
    $this->postJson("/api/v1/organisations/$organisationB/invitations", ['email' => 'worker-b@example.test', 'role' => 'organisation.viewer'])->assertCreated();
    $events = DB::table('outbox_events')->where('event_type', 'organisation.invitation.created.v1')->orderBy('created_at')->get();
    $failedId = (string) Str::ulid();
    DB::table('outbox_events')->insert([
        'id' => $failedId, 'event_type' => 'worker.unsupported', 'aggregate_type' => 'test', 'aggregate_id' => 'test',
        'payload_version' => 1, 'payload' => '{}', 'status' => 'processing', 'available_at' => now(),
        'attempts' => 1, 'locked_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    foreach ($events as $event) {
        DB::table('outbox_events')->where('id', $event->id)->update(['status' => 'processing', 'attempts' => 1, 'locked_at' => now()]);
        app(DeliverOutboxEvent::class)->handle($event->id, 1);
        expect(app()->bound(TenantContext::class))->toBeFalse();
    }
    app(DeliverOutboxEvent::class)->handle($failedId, 1);
    expect(app()->bound(TenantContext::class))->toBeFalse();
    Mail::assertSent(OrganisationInvitationMail::class, fn (OrganisationInvitationMail $mail): bool => $mail->hasTo('worker-a@example.test'));
    Mail::assertSent(OrganisationInvitationMail::class, fn (OrganisationInvitationMail $mail): bool => $mail->hasTo('worker-b@example.test'));
});

it('does not deliver another organisation invitation from a mismatched outbox event', function (): void {
    Mail::fake();
    [, , $organisationA] = createInvitationFixture($this, 'outbox-scope-a');
    $this->postJson("/api/v1/organisations/$organisationA/invitations", ['email' => 'scope-a@example.test', 'role' => 'organisation.viewer'])->assertCreated();
    [, , $organisationB] = createInvitationFixture($this, 'outbox-scope-b');
    $this->postJson("/api/v1/organisations/$organisationB/invitations", ['email' => 'scope-b@example.test', 'role' => 'organisation.viewer'])->assertCreated();

    $events = DB::table('outbox_events')->where('event_type', 'organisation.invitation.created.v1')->orderBy('created_at')->get();
    $eventA = $events->first();
    $eventB = $events->last();
    $eventBPayload = json_decode($eventB->payload, true, flags: JSON_THROW_ON_ERROR);

    DB::table('outbox_events')->where('id', $eventA->id)->update([
        'payload' => json_encode($eventBPayload, JSON_THROW_ON_ERROR),
        'status' => 'processing',
        'attempts' => 1,
        'locked_at' => now(),
    ]);

    app(DeliverOutboxEvent::class)->handle($eventA->id, 1);

    Mail::assertNothingSent();
    expect(DB::table('outbox_events')->where('id', $eventA->id)->value('status'))->toBe('processed');
});

it('completes a legacy organisation-created outbox event without damaging its payload', function (): void {
    [, , $publicId] = createInvitationFixture($this, 'outbox-legacy-event');
    $event = DB::table('outbox_events')->where('event_type', 'organisation.created.v1')->firstOrFail();
    DB::table('outbox_events')->where('id', $event->id)->update(['status' => 'processing', 'attempts' => 1, 'locked_at' => now()]);

    app(DeliverOutboxEvent::class)->handle($event->id, 1);

    expect(DB::table('outbox_events')->where('id', $event->id)->value('status'))->toBe('processed')
        ->and(json_decode(DB::table('outbox_events')->where('id', $event->id)->value('payload'), true)['organisation_id'])->toBeString()
        ->and($publicId)->toBeString();
});

it('rotates invitation tokens on resend and rejects foreign-tenant identifiers and owner-role grants', function (): void {
    [$ownerA, $organisationA, $publicIdA] = createInvitationFixture($this, 'invite-tenant-a');
    $first = $this->postJson("/api/v1/organisations/$publicIdA/invitations", ['email' => 'invitee@example.test', 'role' => 'organisation.driver'])->assertCreated();
    $invitation = OrganisationInvitation::query()->where('public_id', $first->json('data.id'))->firstOrFail();
    $oldEvent = DB::table('outbox_events')->where('event_type', 'organisation.invitation.created.v1')->latest('created_at')->firstOrFail();
    $oldToken = Crypt::decryptString(json_decode($oldEvent->payload, true, flags: JSON_THROW_ON_ERROR)['encrypted_token']);

    $this->postJson("/api/v1/organisations/$publicIdA/invitations", ['email' => 'owner-grant@example.test', 'role' => 'organisation.owner'])->assertForbidden();
    $this->app['auth']->forgetGuards();
    $ownerB = User::factory()->create();
    $this->actingAs($ownerB, 'web');
    $orgB = $this->postJson('/api/v1/organisations', ['name' => 'Invitation B', 'slug' => 'invite-tenant-b', 'type' => 'transport_company'])->assertCreated();
    $publicIdB = $orgB->json('data.id');
    $this->deleteJson("/api/v1/organisations/$publicIdB/invitations/{$invitation->public_id}")->assertNotFound();

    $this->app['auth']->forgetGuards();
    $this->actingAs($ownerA->refresh(), 'web');
    $priorEventIds = DB::table('outbox_events')->where('event_type', 'organisation.invitation.created.v1')->pluck('id')->all();
    $this->postJson("/api/v1/organisations/$publicIdA/invitations/{$invitation->public_id}/resend")->assertOk();
    $latest = DB::table('outbox_events')->where('event_type', 'organisation.invitation.created.v1')->whereNotIn('id', $priorEventIds)->firstOrFail();
    $newToken = Crypt::decryptString(json_decode($latest->payload, true, flags: JSON_THROW_ON_ERROR)['encrypted_token']);
    expect($newToken)->not->toBe($oldToken)
        ->and($invitation->fresh()->token_hash)->toBe(hash('sha256', $newToken));

    $recipient = User::factory()->create(['email' => 'invitee@example.test']);
    $this->app['auth']->forgetGuards();
    $this->actingAs($recipient, 'web');
    $this->postJson('/api/v1/invitations/accept', ['invitation_id' => $invitation->public_id, 'token' => $oldToken])->assertNotFound();
    $this->postJson('/api/v1/invitations/accept', ['invitation_id' => $invitation->public_id, 'token' => $newToken])->assertCreated();
    expect($organisationA->fresh()->memberships()->where('user_id', $recipient->getKey())->count())->toBe(1);
});

it('retries outbox failures with a safe error class and retains terminal failures', function (): void {
    [$owner] = createInvitationFixture($this, 'outbox-retry');
    $id = (string) Str::ulid();
    DB::table('outbox_events')->insert([
        'id' => $id, 'event_type' => 'unsupported.secret_event', 'aggregate_type' => 'test', 'aggregate_id' => 'test',
        'payload_version' => 1, 'payload' => '{"password":"never-record"}', 'status' => 'processing',
        'available_at' => now(), 'attempts' => 1, 'locked_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    app(DeliverOutboxEvent::class)->handle($id, 1);
    $event = DB::table('outbox_events')->where('id', $id)->firstOrFail();
    expect($event->status)->toBe('pending')->and($event->last_error)->toBe('UnexpectedValueException');

    DB::table('outbox_events')->where('id', $id)->update(['status' => 'processing', 'attempts' => 8, 'locked_at' => now()]);
    app(DeliverOutboxEvent::class)->handle($id, 8);
    expect(DB::table('outbox_events')->where('id', $id)->value('status'))->toBe('failed');
    expect(Artisan::call('vanora:outbox-retry', ['eventId' => $id]))->toBe(0)
        ->and(DB::table('outbox_events')->where('id', $id)->value('status'))->toBe('pending')
        ->and(DB::table('outbox_events')->where('id', $id)->value('last_error'))->toBeNull();
});

it('rejects wrong-recipient, expired, and revoked invitation tokens', function (): void {
    [$owner, , $publicId] = createInvitationFixture($this, 'invite-rejections');
    $created = $this->postJson("/api/v1/organisations/$publicId/invitations", ['email' => 'right.person@example.test', 'role' => 'organisation.driver'])->assertCreated();
    $invitation = OrganisationInvitation::query()->where('public_id', $created->json('data.id'))->firstOrFail();
    $event = DB::table('outbox_events')->where('event_type', 'organisation.invitation.created.v1')
        ->where('aggregate_id', $invitation->public_id)->firstOrFail();
    $token = Crypt::decryptString(json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR)['encrypted_token']);

    $wrongRecipient = User::factory()->create(['email' => 'wrong.person@example.test']);
    $this->app['auth']->forgetGuards();
    $this->actingAs($wrongRecipient, 'web');
    $this->postJson('/api/v1/invitations/accept', ['invitation_id' => $invitation->public_id, 'token' => $token])->assertNotFound();

    $this->app['auth']->forgetGuards();
    $this->actingAs($owner->refresh(), 'web');
    $invitation->forceFill(['expires_at' => now()->subMinute()])->save();
    $this->deleteJson("/api/v1/organisations/$publicId/invitations/{$invitation->public_id}")->assertOk();
    $recipient = User::factory()->create(['email' => 'right.person@example.test']);
    $this->app['auth']->forgetGuards();
    $this->actingAs($recipient, 'web');
    $this->postJson('/api/v1/invitations/accept', ['invitation_id' => $invitation->public_id, 'token' => $token])->assertNotFound();
});
