<?php

use App\Domains\Bookings\Actions\CreateBookingFromAcceptedQuotation;
use App\Domains\Documents\SimplePdf;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Outbox\DeliverOutboxEvent;
use App\Domains\Payments\Actions\RecordFinancialEntry;
use App\Domains\Quotations\Actions\AcceptQuotationRevision;
use App\Domains\Quotations\Actions\CreateQuotationDraft;
use App\Domains\Quotations\Actions\IssueQuotationRevision;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Mail\BookingUpdateMail;
use App\Mail\QuotationUpdateMail;
use App\Models\QuotationLineItem;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\TransportService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

it('builds a parseable PDF with escaped operator supplied strings', function (): void {
    $pdf = app(SimplePdf::class)->render('Quote (approved)', ['Line one', 'Customer typed: sofa (large)\\ fragile', 'Amount: GBP 125.00']);
    expect($pdf)->toStartWith('%PDF-1.4')->toContain('xref')->toContain('%%EOF');
});

it('embeds the supplied brand logo in a quotation PDF when available', function (): void {
    $pdf = app(SimplePdf::class)->render('Customer quotation', ['Quotation details'], '#1800FF', resource_path('branding/man-with-a-van-master-logo.png'));

    expect($pdf)->toContain('/Subtype /Image')->toContain('/Im1 Do')->toContain('Customer quotation');
});

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
    $this->providerUser = User::factory()->create(['email_verified_at' => now()]);
    $this->provider = app(RegisterOrganisation::class)->handle($this->providerUser, ['name' => 'Document Provider', 'slug' => 'document-provider', 'type' => 'transport_company'], null);
    $this->provider->forceFill(['status' => 'active', 'verification_status' => 'approved'])->save();
    $service = TransportService::factory()->create();
    $this->quoteRequest = QuoteRequest::query()->create(['provider_organisation_id' => $this->provider->getKey(), 'contact_name' => 'Document Customer',
        'contact_email' => 'document-customer@example.test', 'channel' => 'direct', 'transport_service_id' => $service->getKey(), 'journey' => [],
        'collection_access' => [], 'delivery_access' => [], 'status' => 'submitted', 'inventory_confirmed' => true, 'contact_verified_at' => now()]);
    $quotation = app(CreateQuotationDraft::class)->handle($this->quoteRequest, $this->providerUser);
    $pricing = ['currency' => 'GBP', 'subtotal_minor' => 12500, 'discount_minor' => 0, 'tax_minor' => 2500, 'total_minor' => 15000,
        'rate_card_version_id' => null, 'manual_review_reasons' => [], 'lines' => [['code' => 'transport', 'description' => 'Transport service', 'quantity' => '1', 'unit' => 'job', 'unit_rate_minor' => 12500,
            'net_minor' => 12500, 'discount_minor' => 0, 'tax_minor' => 2500, 'total_minor' => 15000]]];
    $snapshot = ['inventory_confirmed' => true, 'request_fingerprint' => app(QuoteRequestFingerprint::class)->make($this->quoteRequest), 'manual_review_reasons' => []];
    $draft = $quotation->revisions()->firstOrFail();
    $draftSnapshot = $draft->snapshot;
    $draftSnapshot['calculation'] = ['pricing' => $pricing, 'snapshot' => $snapshot];
    $draft->forceFill(['snapshot' => $draftSnapshot])->save();
    app(IssueQuotationRevision::class)->handle($quotation, $this->providerUser, 'fixed', $snapshot, $pricing, now()->addDays(3));
    $this->customer = User::factory()->create(['email' => 'document-customer@example.test', 'email_verified_at' => now()]);
    $this->quoteRequest->forceFill(['customer_user_id' => $this->customer->getKey()])->save();
    app(AcceptQuotationRevision::class)->handle($quotation, 1, $this->customer);
    $this->quotation = $quotation->fresh();
});

it('serves quotation PDFs only to the owning customer or verified guest request', function (): void {
    $path = '/api/v1/quotations/'.$this->quotation->public_id.'/document';
    $this->getJson($path)->assertUnauthorized();
    $this->actingAs($this->customer, 'web');
    $response = $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4', false);
    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
    $other = User::factory()->create(['email_verified_at' => now()]);
    $this->app['auth']->forgetGuards();
    $this->actingAs($other, 'web');
    $this->get($path)->assertNotFound();
});

it('generates a requested historical quotation PDF from its immutable revision snapshot', function (): void {
    $firstRevision = $this->quotation->revisions()->firstOrFail();
    $revision = QuotationRevision::query()->create([
        'quotation_id' => $this->quotation->getKey(), 'revision_number' => 2, 'type' => 'fixed', 'status' => 'draft', 'currency' => 'GBP',
        'subtotal_minor' => 22000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 22000, 'rate_card_version_id' => null,
        'snapshot' => $firstRevision->snapshot, 'terms_version' => 'terms-2', 'customer_terms' => 'Revised terms apply.', 'valid_until' => now()->addDays(4),
        'issued_at' => null, 'created_by' => $this->providerUser->getKey(),
    ]);
    QuotationLineItem::query()->create(['quotation_revision_id' => $revision->getKey(), 'position' => 0, 'code' => 'transport', 'description' => 'Revised service',
        'quantity' => '1', 'unit' => 'job', 'unit_rate_minor' => 22000, 'net_minor' => 22000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 22000, 'metadata' => []]);
    $revision->forceFill(['status' => 'issued', 'issued_at' => now()])->save();
    $this->quotation->forceFill(['latest_revision' => 2, 'status' => 'issued'])->save();
    $this->actingAs($this->customer, 'web');

    $base = '/api/v1/quotations/'.$this->quotation->public_id.'/document';
    $this->get($base.'?revision=1')->assertOk()->assertSee('Total: GBP 150.00', false)->assertSee('Transport service', false);
    $this->get($base.'?revision=2')->assertOk()->assertSee('Total: GBP 220.00', false)->assertSee('Revised service', false)->assertSee('Revised terms apply.', false);
});

it('issues a receipt only for a confirmed payment on the customer booking', function (): void {
    $booking = app(CreateBookingFromAcceptedQuotation::class)->handle($this->quotation, $this->customer->getKey(), false);
    $payment = app(RecordFinancialEntry::class)->handle($this->provider->getKey(), $booking->public_id, $this->providerUser->getKey(), [
        'kind' => 'payment', 'amount_minor' => 5000, 'currency' => 'GBP', 'method' => 'bank_transfer', 'idempotency_key' => 'receipt-test-1',
        'reason' => 'Verified bank transfer', 'occurred_at' => now()->utc()->toISOString(),
    ]);
    $this->actingAs($this->customer, 'web');
    $this->get('/api/v1/bookings/'.$booking->public_id.'/document')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee($booking->booking_reference, false);
    $path = '/api/v1/bookings/'.$booking->public_id.'/receipts/'.$payment['public_id'];
    $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('Payment receipt', false);
    $this->get('/api/v1/bookings/'.$booking->public_id.'/receipts/not-a-payment')->assertNotFound();
    $other = User::factory()->create(['email_verified_at' => now()]);
    $this->app['auth']->forgetGuards();
    $this->actingAs($other, 'web');
    $this->get($path)->assertNotFound();
});

it('delivers quotation lifecycle mail through the existing outbox and does not redeliver a processed event', function (): void {
    Mail::fake();
    $eventId = (string) Str::ulid();
    DB::table('outbox_events')->insert([
        'id' => $eventId, 'event_type' => 'QuotationIssued.v1', 'aggregate_type' => 'quotation',
        'aggregate_id' => $this->quotation->public_id, 'organisation_id' => $this->provider->getKey(),
        'payload_version' => 1, 'payload' => json_encode(['quotation_id' => $this->quotation->public_id, 'revision' => 1, 'amount_minor' => 15000, 'currency' => 'GBP'], JSON_THROW_ON_ERROR),
        'status' => 'processing', 'available_at' => now(), 'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    app(DeliverOutboxEvent::class)->handle($eventId, 1);
    app(DeliverOutboxEvent::class)->handle($eventId, 1);

    Mail::assertSent(QuotationUpdateMail::class, 1);
    expect(DB::table('outbox_events')->where('id', $eventId)->value('status'))->toBe('processed');
    expect(json_decode(DB::table('outbox_events')->where('id', $eventId)->value('payload'), true))->toMatchArray(['quotation_id' => $this->quotation->public_id, 'revision' => 1]);
});

it('delivers booking lifecycle updates once through the existing outbox', function (): void {
    Mail::fake();
    $booking = app(CreateBookingFromAcceptedQuotation::class)->handle($this->quotation, $this->customer->getKey(), false);
    $eventId = (string) Str::ulid();
    DB::table('outbox_events')->insert([
        'id' => $eventId, 'event_type' => 'BookingConfirmed.v1', 'aggregate_type' => 'booking',
        'aggregate_id' => $booking->public_id, 'organisation_id' => $this->provider->getKey(),
        'payload_version' => 1, 'payload' => json_encode(['booking_id' => $booking->public_id, 'status' => 'confirmed'], JSON_THROW_ON_ERROR),
        'status' => 'processing', 'available_at' => now(), 'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    app(DeliverOutboxEvent::class)->handle($eventId, 1);
    app(DeliverOutboxEvent::class)->handle($eventId, 1);

    Mail::assertSent(BookingUpdateMail::class, 1);
    Mail::assertSent(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->reference === $booking->booking_reference);
    expect(DB::table('outbox_events')->where('id', $eventId)->value('status'))->toBe('processed');
});
