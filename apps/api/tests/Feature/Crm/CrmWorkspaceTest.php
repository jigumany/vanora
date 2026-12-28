<?php

use App\Domains\Bookings\Actions\CreateBookingFromAcceptedQuotation;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Outbox\DeliverOutboxEvent;
use App\Domains\Quotations\Actions\AcceptQuotationRevision;
use App\Domains\Quotations\Actions\CreateQuotationDraft;
use App\Domains\Quotations\Actions\IssueQuotationRevision;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Mail\CrmCustomerMessageMail;
use App\Models\AccessRole;
use App\Models\OrganisationMembership;
use App\Models\QuoteRequest;
use App\Models\TransportService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\Phase04PermissionsSeeder;
use Database\Seeders\Phase05PermissionsSeeder;
use Database\Seeders\Phase08CrmPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
    $this->seed(Phase04PermissionsSeeder::class);
    $this->seed(Phase05PermissionsSeeder::class);
    $this->seed(Phase08CrmPermissionsSeeder::class);
    $this->customer = User::factory()->create(['email_verified_at' => now()]);
    $this->provider = app(RegisterOrganisation::class)->handle($this->customer, ['name' => 'CRM Workspace Provider', 'slug' => 'crm-workspace-provider', 'type' => 'transport_company'], null);
    $this->provider->forceFill(['status' => 'active', 'verification_status' => 'approved'])->save();
    $this->service = TransportService::factory()->create();
});

function createCrmRequest(object $provider, object $service, string $email, string $name): QuoteRequest
{
    return QuoteRequest::query()->create([
        'provider_organisation_id' => $provider->getKey(), 'contact_name' => $name, 'contact_email' => $email,
        'contact_phone' => '+44123456789', 'channel' => 'direct', 'transport_service_id' => $service->getKey(),
        'journey' => ['collection' => ['postcode' => 'PR1 1AA'], 'delivery' => ['postcode' => 'BB1 1AA']],
        'collection_access' => [], 'delivery_access' => [], 'status' => 'submitted', 'inventory_confirmed' => false,
        'contact_verified_at' => now(),
    ]);
}

it('lists and consolidates customers only from the selected tenant', function (): void {
    $request = createCrmRequest($this->provider, $this->service, 'move@example.test', 'Move Customer');
    app(CreateQuotationDraft::class)->handle($request, $this->customer);
    $otherUser = User::factory()->create(['email_verified_at' => now()]);
    $otherProvider = app(RegisterOrganisation::class)->handle($otherUser, ['name' => 'Other CRM Provider', 'slug' => 'other-crm-provider', 'type' => 'transport_company'], null);
    createCrmRequest($otherProvider, $this->service, 'private@example.test', 'Private Customer');

    $response = $this->actingAs($this->customer)->getJson('/api/v1/organisations/'.$this->provider->public_id.'/customers');

    $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'move@example.test')->assertJsonPath('data.0.quotation_count', 1);
    $detail = $this->getJson('/api/v1/organisations/'.$this->provider->public_id.'/customers/'.$request->public_id);
    $detail->assertOk()->assertJsonPath('data.name', 'Move Customer')->assertJsonPath('data.email', 'move@example.test');
});

it('returns permission-scoped organisation dashboard aggregates', function (): void {
    createCrmRequest($this->provider, $this->service, 'move@example.test', 'Move Customer');
    $otherUser = User::factory()->create(['email_verified_at' => now()]);
    $otherProvider = app(RegisterOrganisation::class)->handle($otherUser, ['name' => 'Other CRM Provider', 'slug' => 'other-crm-provider', 'type' => 'transport_company'], null);
    createCrmRequest($otherProvider, $this->service, 'private@example.test', 'Private Customer');

    $this->actingAs($this->customer)->getJson('/api/v1/organisations/'.$this->provider->public_id.'/overview')
        ->assertOk()->assertJsonPath('data.metrics.requests_to_review', 1)
        ->assertJsonPath('data.metrics.quotes_to_prepare', 0)
        ->assertJsonPath('data.metrics.bookings_to_confirm', 0)
        ->assertJsonPath('data.metrics.outstanding_invoice_count', 0)
        ->assertJsonCount(0, 'data.recent_quotations');
});

it('keeps CRM access explicit for organisation roles and separate from platform roles', function (): void {
    $base = '/api/v1/organisations/'.$this->provider->public_id;
    $roleUser = function (string $roleKey): User {
        $user = User::factory()->create(['email_verified_at' => now()]);
        OrganisationMembership::query()->create([
            'organisation_id' => $this->provider->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => AccessRole::query()->where('key', $roleKey)->firstOrFail()->getKey(),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return $user;
    };

    $finance = $roleUser('organisation.finance');
    $dispatcher = $roleUser('organisation.dispatcher');
    $driver = $roleUser('organisation.driver');
    $viewer = $roleUser('organisation.viewer');
    $platformAdministrator = User::factory()->create(['email_verified_at' => now()]);
    $platformRole = AccessRole::query()->where('key', 'platform.super_administrator')->firstOrFail();
    $platformAdministrator->platformRoles()->attach($platformRole->getKey(), ['assigned_by' => $platformAdministrator->getKey()]);

    $this->actingAs($finance)->getJson($base.'/invoices')->assertOk();
    $this->actingAs($finance)->getJson($base.'/communications')->assertOk();
    $this->actingAs($finance)->postJson($base.'/communications', [
        'customer_email' => 'move@example.test', 'channel' => 'email', 'subject' => 'Finance cannot draft',
    ])->assertForbidden();
    $this->actingAs($dispatcher)->getJson($base.'/customers')->assertOk();
    $this->actingAs($dispatcher)->getJson($base.'/communications')->assertOk();
    $this->actingAs($driver)->getJson($base.'/customers')->assertForbidden();
    $this->actingAs($viewer)->getJson($base.'/invoices')->assertForbidden();
    $this->actingAs($platformAdministrator)->getJson($base.'/customers')->assertNotFound();
});

it('persists an internal note on a tenant-scoped conversation without external delivery', function (): void {
    $request = createCrmRequest($this->provider, $this->service, 'move@example.test', 'Move Customer');
    $quotation = app(CreateQuotationDraft::class)->handle($request, $this->customer);
    $base = '/api/v1/organisations/'.$this->provider->public_id;
    $conversation = $this->actingAs($this->customer)->postJson($base.'/communications', [
        'customer_email' => 'move@example.test', 'quote_request_id' => $request->public_id, 'quotation_id' => $quotation->public_id, 'channel' => 'email', 'subject' => 'Move follow-up',
    ])->assertCreated()->assertJsonPath('data.quotation_id', $quotation->public_id)->assertJsonMissingPath('data.customer_key')->json('data.public_id');

    $this->postJson($base.'/communications/'.$conversation.'/messages', ['kind' => 'note', 'body' => 'Call to confirm the access details.'])
        ->assertCreated()->assertJsonPath('data.delivery_status', 'internal');

    expect(DB::table('crm_messages')->where('organisation_id', $this->provider->getKey())->where('conversation_id', DB::table('crm_conversations')->where('public_id', $conversation)->value('id'))->count())->toBe(1);
    expect(DB::table('outbox_events')->where('event_type', 'crm.message.email-requested.v1')->count())->toBe(0);
});

it('marks email as sent only after the outbox mail transport succeeds', function (): void {
    Mail::fake();
    config(['mail.default' => 'smtp']);
    $request = createCrmRequest($this->provider, $this->service, 'move@example.test', 'Move Customer');
    $base = '/api/v1/organisations/'.$this->provider->public_id;
    $conversation = $this->actingAs($this->customer)->postJson($base.'/communications', [
        'customer_email' => 'move@example.test', 'quote_request_id' => $request->public_id, 'channel' => 'email',
    ])->assertCreated()->json('data.public_id');

    $message = $this->postJson($base.'/communications/'.$conversation.'/messages', [
        'kind' => 'email', 'subject' => 'Your move', 'body' => 'We have received your request.',
    ])->assertCreated()->assertJsonPath('data.delivery_status', 'queued')->json('data.public_id');
    $eventId = DB::table('outbox_events')->where('event_type', 'crm.message.email-requested.v1')->value('id');
    DB::table('outbox_events')->where('id', $eventId)->update(['status' => 'processing', 'attempts' => 1]);

    app(DeliverOutboxEvent::class)->handle($eventId, 1);

    Mail::assertSent(CrmCustomerMessageMail::class);
    expect(DB::table('crm_messages')->where('organisation_id', $this->provider->getKey())->where('public_id', $message)->value('delivery_status'))->toBe('sent');
});

it('issues an immutable invoice from the accepted quotation amount', function (): void {
    $request = createCrmRequest($this->provider, $this->service, 'invoice-customer@example.test', 'Invoice Customer');
    $quotation = app(CreateQuotationDraft::class)->handle($request, $this->customer);
    $pricing = ['currency' => 'GBP', 'subtotal_minor' => 12500, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 12500,
        'rate_card_version_id' => null, 'manual_review_reasons' => [], 'lines' => [[
            'code' => 'base', 'description' => 'Transport service', 'quantity' => '1', 'unit' => 'job', 'unit_rate_minor' => 12500,
            'net_minor' => 12500, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 12500,
        ]]];
    $snapshot = ['inventory_confirmed' => true, 'request_fingerprint' => app(QuoteRequestFingerprint::class)->make($request), 'manual_review_reasons' => []];
    $draft = $quotation->revisions()->firstOrFail();
    $stored = $draft->snapshot;
    $stored['calculation'] = ['pricing' => $pricing, 'snapshot' => $snapshot];
    $draft->forceFill(['snapshot' => $stored])->save();
    app(IssueQuotationRevision::class)->handle($quotation, $this->customer, 'fixed', $snapshot, $pricing, now()->addDays(3));
    app(AcceptQuotationRevision::class)->handle($quotation, 1, null, true);
    $booking = app(CreateBookingFromAcceptedQuotation::class)->handle($quotation, null, true);
    $base = '/api/v1/organisations/'.$this->provider->public_id;

    $first = $this->actingAs($this->customer)->postJson($base.'/bookings/'.$booking->public_id.'/invoices')->assertCreated()
        ->assertJsonPath('data.total_minor', 12500)->assertJsonPath('data.currency', 'GBP')->assertJsonCount(1, 'data.lines')->json('data.id');
    $this->postJson($base.'/bookings/'.$booking->public_id.'/invoices')->assertOk()->assertJsonPath('data.id', $first);
    expect(DB::table('invoices')->where('organisation_id', $this->provider->getKey())->count())->toBe(1);
});

it('does not reveal a conversation through another tenant route', function (): void {
    $request = createCrmRequest($this->provider, $this->service, 'move@example.test', 'Move Customer');
    $otherUser = User::factory()->create(['email_verified_at' => now()]);
    $otherProvider = app(RegisterOrganisation::class)->handle($otherUser, ['name' => 'Other CRM Provider', 'slug' => 'other-crm-provider', 'type' => 'transport_company'], null);
    $base = '/api/v1/organisations/'.$this->provider->public_id;
    $conversation = $this->actingAs($this->customer)->postJson($base.'/communications', ['customer_email' => 'move@example.test', 'quote_request_id' => $request->public_id, 'channel' => 'email'])->assertCreated()->json('data.public_id');

    $this->actingAs($otherUser)->getJson('/api/v1/organisations/'.$otherProvider->public_id.'/communications/'.$conversation.'/messages')->assertNotFound();
});
