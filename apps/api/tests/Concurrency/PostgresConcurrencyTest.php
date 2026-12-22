<?php

use App\Domains\Organisations\Actions\InviteOrganisationMember;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Quotations\Actions\CreateQuotationDraft;
use App\Domains\Quotations\Actions\IssueQuotationRevision;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Models\AccessRole;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\QuoteRequest;
use App\Models\QuoteRequestImage;
use App\Models\TransportService;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

function concurrencyWorker(array $args, array $environment = [])
{
    return Process::path(base_path())->env(['DB_DATABASE' => 'vanora_test', 'DB_SEARCH_PATH' => 'public', 'APP_ENV' => 'testing', 'REDIS_PREFIX' => 'vanora_backend_test_', 'HORIZON_PREFIX' => 'vanora_backend_test_horizon:', ...$environment])
        ->timeout(120)->start(['php', 'tests/Support/concurrency-worker.php', 'public', ...$args]);
}

function waitForChildren(array $processes): array
{
    $deadline = microtime(true) + 120;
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

    expect(collect($results)->filter(fn ($result) => $result->successful())->count())->toBe(1,
        collect($results)->map(fn ($result) => $result->output().$result->errorOutput())->implode("\n"))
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

    expect(collect($results)->filter(fn ($result) => $result->successful())->count())->toBe(1,
        collect($results)->map(fn ($result) => $result->output().$result->errorOutput())->implode("\n"))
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

it('enforces one monthly organisation analysis budget across concurrent PostgreSQL processes', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $organisation = app(RegisterOrganisation::class)->handle($owner,
        ['name' => 'Recognition Budget Concurrency', 'slug' => 'recognition-budget-'.Str::lower(Str::random(8)), 'type' => 'transport_company'], null);
    $service = TransportService::factory()->create();
    $quotes = [];
    foreach (['budget-one@example.test', 'budget-two@example.test'] as $email) {
        $quote = QuoteRequest::query()->create(['provider_organisation_id' => $organisation->getKey(), 'contact_name' => 'Customer',
            'contact_email' => $email, 'channel' => 'direct', 'transport_service_id' => $service->getKey(),
            'journey' => [], 'collection_access' => [], 'delivery_access' => [], 'status' => 'submitted', 'contact_verified_at' => now()]);
        QuoteRequestImage::query()->create(['provider_organisation_id' => $organisation->getKey(), 'quote_request_id' => $quote->getKey(),
            'disk' => 'intelligence', 'prepared_storage_key' => 'prepared/fixture.jpg', 'mime_type' => 'image/jpeg',
            'file_size_bytes' => 100, 'content_sha256' => hash('sha256', $email), 'processing_status' => 'ready',
            'security_status' => 'scanner_approved', 'prepared_retention_expires_at' => now()->addDays(90)]);
        $quotes[] = $quote;
    }
    $environment = ['INTELLIGENCE_ORG_MONTHLY_ANALYSIS_LIMIT' => '1', 'INTELLIGENCE_PROVIDER' => 'fake'];
    $processes = [
        concurrencyWorker(['inventory-analysis-start', (string) $quotes[0]->getKey(), 'one'], $environment),
        concurrencyWorker(['inventory-analysis-start', (string) $quotes[1]->getKey(), 'two'], $environment),
    ];
    $results = waitForChildren($processes);
    expect(collect($results)->filter(fn ($result) => $result->successful())->count())->toBe(1,
        collect($results)->map(fn ($result) => $result->output().$result->errorOutput())->implode("\n"))
        ->and((int) DB::table('inventory_analysis_budgets')->where('scope_type', 'organisation')
            ->where('scope_key', (string) $organisation->getKey())->value('analysis_count'))->toBe(1);
});

it('accepts the same issued quotation idempotently across independent PostgreSQL processes', function (): void {
    $this->seed(AccessControlSeeder::class);
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $organisation = app(RegisterOrganisation::class)->handle($owner, ['name' => 'Concurrent Quotes', 'slug' => 'concurrent-quotes', 'type' => 'transport_company'], null);
    $organisation->forceFill(['status' => 'active', 'verification_status' => 'approved'])->save();
    $service = TransportService::factory()->create();
    $request = QuoteRequest::query()->create(['provider_organisation_id' => $organisation->getKey(), 'contact_name' => 'Customer',
        'contact_email' => 'concurrent-customer@example.test', 'channel' => 'direct', 'transport_service_id' => $service->getKey(),
        'journey' => [], 'collection_access' => [], 'delivery_access' => [], 'status' => 'submitted',
        'inventory_confirmed' => true, 'contact_verified_at' => now()]);
    $quotation = app(CreateQuotationDraft::class)->handle($request, $owner);
    $pricing = ['currency' => 'GBP', 'subtotal_minor' => 4200, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 4200,
        'rate_card_version_id' => null, 'manual_review_reasons' => [], 'lines' => [[
            'code' => 'base', 'description' => 'Transport', 'quantity' => '1', 'unit' => 'job', 'unit_rate_minor' => 4200,
            'net_minor' => 4200, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 4200,
        ]]];
    $snapshot = ['inventory_confirmed' => true, 'request_fingerprint' => app(QuoteRequestFingerprint::class)->make($request), 'manual_review_reasons' => []];
    $draft = $quotation->revisions()->firstOrFail();
    $draftSnapshot = $draft->snapshot;
    $draftSnapshot['calculation'] = ['pricing' => $pricing, 'snapshot' => $snapshot];
    $draft->forceFill(['snapshot' => $draftSnapshot])->save();
    app(IssueQuotationRevision::class)->handle($quotation, $owner, 'fixed', $snapshot, $pricing, now()->addDays(3));

    $results = waitForChildren([
        concurrencyWorker(['quotation-accept', (string) $quotation->getKey(), '1']),
        concurrencyWorker(['quotation-accept', (string) $quotation->getKey(), '1']),
    ]);

    expect(collect($results)->every(fn ($result) => $result->successful()))->toBeTrue(collect($results)->map(fn ($result) => $result->output().$result->errorOutput())->implode("\n"))
        ->and(DB::table('quotation_acceptances')->where('quotation_id', $quotation->getKey())->count())->toBe(1)
        ->and(DB::table('outbox_events')->where('event_type', 'QuotationAccepted.v1')->where('aggregate_id', $quotation->public_id)->count())->toBe(1);

    $bookingResults = waitForChildren([
        concurrencyWorker(['booking-create', (string) $quotation->getKey()]),
        concurrencyWorker(['booking-create', (string) $quotation->getKey()]),
    ]);
    $booking = DB::table('bookings')->where('quotation_acceptance_id', DB::table('quotation_acceptances')->where('quotation_id', $quotation->getKey())->value('id'))->first();
    expect(collect($bookingResults)->every(fn ($result) => $result->successful()))->toBeTrue(collect($bookingResults)->map(fn ($result) => $result->output().$result->errorOutput())->implode("\n"))
        ->and(DB::table('bookings')->where('quotation_acceptance_id', DB::table('quotation_acceptances')->where('quotation_id', $quotation->getKey())->value('id'))->count())->toBe(1)
        ->and(DB::table('outbox_events')->where('event_type', 'BookingCreated.v1')->where('aggregate_id', $booking->public_id)->count())->toBe(1);

    $vehicleType = VehicleType::factory()->create();
    $vehicle = new Vehicle;
    $vehicle->forceFill(['organisation_id' => $organisation->getKey(), 'vehicle_type_id' => $vehicleType->getKey(), 'registration_number' => 'CONCURRENT-1', 'status' => 'draft'])->save();
    $startsAt = now()->addDays(10)->utc();
    $endsAt = $startsAt->copy()->addHours(2);
    $reservationResults = waitForChildren([
        concurrencyWorker(['reservation-create', (string) $organisation->getKey(), (string) $booking->id, (string) $vehicle->getKey(), (string) $owner->getKey(), $startsAt->toISOString(), $endsAt->toISOString()]),
        concurrencyWorker(['reservation-create', (string) $organisation->getKey(), (string) $booking->id, (string) $vehicle->getKey(), (string) $owner->getKey(), $startsAt->toISOString(), $endsAt->toISOString()]),
    ]);
    expect(collect($reservationResults)->filter(fn ($result) => $result->successful())->count())->toBe(1)
        ->and(DB::table('resource_reservations')->where('organisation_id', $organisation->getKey())->where('resource_type', 'vehicle')->where('resource_id', $vehicle->getKey())->whereIn('status', ['held', 'confirmed'])->count())->toBe(1);
});
