<?php

use App\Domains\Organisations\Actions\InviteOrganisationMember;
use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

function concurrencyWorker(array $args, array $environment = [])
{
    return Process::path(base_path())->env(['DB_DATABASE' => 'vanora_test', 'DB_SEARCH_PATH' => 'public', 'APP_ENV' => 'testing', 'REDIS_PREFIX' => 'vanora_backend_test_', 'HORIZON_PREFIX' => 'vanora_backend_test_horizon:', ...$environment])
        ->timeout(30)->start(['php', 'tests/Support/concurrency-worker.php', 'public', ...$args]);
}

function waitForChildren(array $processes): array
{
    $deadline = microtime(true) + 30;
    while (microtime(true) < $deadline) {
        $complete = true;
        foreach ($processes as $process) {
            if ($process->running()) {
                $complete = false;
                break;
            }
        }
        if ($complete) {
            break;
        }
        usleep(20_000);
    }

    return array_map(fn ($process) => $process->wait(), $processes);
}

it('serializes simultaneous last-owner suspension attempts across independent PostgreSQL processes', function (): void {
    $this->seed(AccessControlSeeder::class);
    $ownerRole = AccessRole::query()->where('key', 'organisation.owner')->firstOrFail();
    $first = User::factory()->create();
    $second = User::factory()->create();
    $organisation = new Organisation;
    $organisation->forceFill(['name' => 'Concurrency Owners', 'slug' => 'concurrency-owners', 'type' => 'transport_company', 'created_by' => $first->getKey()])->save();
    $firstMembership = OrganisationMembership::query()->create(['organisation_id' => $organisation->getKey(), 'user_id' => $first->getKey(), 'role_id' => $ownerRole->getKey(), 'status' => 'active']);
    $secondMembership = OrganisationMembership::query()->create(['organisation_id' => $organisation->getKey(), 'user_id' => $second->getKey(), 'role_id' => $ownerRole->getKey(), 'status' => 'active']);

    $firstProcess = concurrencyWorker(['membership', (string) $organisation->getKey(), (string) $first->getKey(), (string) $secondMembership->getKey()]);
    $secondProcess = concurrencyWorker(['membership', (string) $organisation->getKey(), (string) $second->getKey(), (string) $firstMembership->getKey()]);
    $results = waitForChildren([$firstProcess, $secondProcess]);

    expect(collect($results)->filter(fn ($result) => $result->successful())->count())->toBe(1)
        ->and(OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->where('role_id', $ownerRole->getKey())->where('status', 'active')->count())->toBe(1);
});

it('accepts a single invitation once under concurrent independent PostgreSQL processes', function (): void {
    $this->seed(AccessControlSeeder::class);
    $ownerRole = AccessRole::query()->where('key', 'organisation.owner')->firstOrFail();
    $owner = User::factory()->create();
    $recipient = User::factory()->create(['email' => 'parallel-invitee@example.test']);
    $organisation = new Organisation;
    $organisation->forceFill(['name' => 'Concurrency Invites', 'slug' => 'concurrency-invites', 'type' => 'transport_company', 'created_by' => $owner->getKey()])->save();
    OrganisationMembership::query()->create(['organisation_id' => $organisation->getKey(), 'user_id' => $owner->getKey(), 'role_id' => $ownerRole->getKey(), 'status' => 'active']);
    $invitation = app(InviteOrganisationMember::class)->create($organisation, $owner, ['email' => $recipient->email, 'role' => 'organisation.viewer'], null);
    $outbox = DB::table('outbox_events')->where('event_type', 'organisation.invitation.created.v1')->where('aggregate_id', $invitation->public_id)->firstOrFail();
    $token = Crypt::decryptString(json_decode($outbox->payload, true, flags: JSON_THROW_ON_ERROR)['encrypted_token']);

    $processes = [
        concurrencyWorker(['accept', (string) $recipient->getKey(), $invitation->public_id], ['VANORA_TEST_INVITATION_TOKEN' => $token]),
        concurrencyWorker(['accept', (string) $recipient->getKey(), $invitation->public_id], ['VANORA_TEST_INVITATION_TOKEN' => $token]),
    ];
    $results = waitForChildren($processes);

    expect(collect($results)->filter(fn ($result) => $result->successful())->count())->toBe(1)
        ->and(OrganisationMembership::query()->where('organisation_id', $organisation->getKey())->where('user_id', $recipient->getKey())->count())->toBe(1)
        ->and($invitation->fresh()->accepted_at)->not->toBeNull();
});

it('claims an outbox event only once when independent relay processes run concurrently', function (): void {
    expect(DB::transactionLevel())->toBe(0);
    $eventId = (string) Str::ulid();
    DB::table('outbox_events')->insert([
        'id' => $eventId, 'event_type' => 'organisation.created.v1', 'aggregate_type' => 'organisation', 'aggregate_id' => 'test',
        'payload_version' => 1, 'payload' => json_encode(['organisation_id' => 'test'], JSON_THROW_ON_ERROR), 'status' => 'pending',
        'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $results = waitForChildren([concurrencyWorker(['relay']), concurrencyWorker(['relay'])]);
    expect(collect($results)->every(fn ($result) => $result->successful()))->toBeTrue()
        ->and((int) DB::table('outbox_events')->where('id', $eventId)->value('attempts'))->toBe(1, collect($results)->map(fn ($result) => $result->output().$result->errorOutput())->implode("\n"));
});
