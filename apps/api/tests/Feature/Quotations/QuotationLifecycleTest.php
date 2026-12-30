<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Quotations\Actions\AcceptQuotationRevision;
use App\Domains\Quotations\Actions\CreateQuotationDraft;
use App\Domains\Quotations\Actions\IssueQuotationRevision;
use App\Domains\Quotations\Actions\RecordManualQuotationPrice;
use App\Domains\Quotations\Actions\ReviseQuotation;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Models\QuoteRequest;
use App\Models\TransportService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\Phase04PermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
    $this->owner = User::factory()->create(['email_verified_at' => now()]);
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Quote Provider', 'slug' => 'quote-provider', 'type' => 'transport_company'], null);
    $this->organisation->forceFill(['status' => 'active', 'verification_status' => 'approved'])->save();
    $this->service = TransportService::factory()->create();
    $this->quoteRequest = QuoteRequest::query()->create([
        'provider_organisation_id' => $this->organisation->getKey(), 'contact_name' => 'Customer', 'contact_email' => 'customer@example.test',
        'channel' => 'direct', 'transport_service_id' => $this->service->getKey(), 'journey' => [], 'collection_access' => [], 'delivery_access' => [],
        'status' => 'submitted', 'inventory_confirmed' => true, 'contact_verified_at' => now(),
    ]);
});

it('creates a tenant sequence number and stable request snapshot for a draft quotation', function (): void {
    $quotation = app(CreateQuotationDraft::class)->handle($this->quoteRequest, $this->owner);
    expect($quotation->quote_number)->toBe('VN-Q-0000001')->and($quotation->provider_organisation_id)->toBe($this->organisation->getKey());
    expect($quotation->revisions->first()->snapshot['quote_request']['contact_email'])->toBe('customer@example.test');
    $this->quoteRequest->forceFill(['contact_email' => 'changed@example.test'])->save();
    expect($quotation->revisions->first()->fresh()->snapshot['quote_request']['contact_email'])->toBe('customer@example.test');
});

it('allows the provider to create a draft before guest email verification', function (): void {
    $this->quoteRequest->forceFill(['contact_verified_at' => null])->save();
    $quotation = app(CreateQuotationDraft::class)->handle($this->quoteRequest->fresh(), $this->owner);
    expect($quotation->status)->toBe('draft')->and($this->quoteRequest->fresh()->contact_verified_at)->toBeNull();
});

it('issues an immutable itemized fixed revision and accepts it idempotently for the verified guest', function (): void {
    $quotation = app(CreateQuotationDraft::class)->handle($this->quoteRequest, $this->owner);
    $pricing = ['currency' => 'GBP', 'subtotal_minor' => 12500, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 12500,
        'rate_card_version_id' => null, 'manual_review_reasons' => [], 'lines' => [[
            'code' => 'base', 'description' => 'Transport service', 'quantity' => '1', 'unit' => 'job', 'unit_rate_minor' => 12500,
            'net_minor' => 12500, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 12500,
        ]]];
    $snapshot = ['inventory_confirmed' => true, 'request_fingerprint' => app(QuoteRequestFingerprint::class)->make($this->quoteRequest), 'manual_review_reasons' => []];
    $draft = $quotation->revisions()->firstOrFail();
    $draftSnapshot = $draft->snapshot;
    $draftSnapshot['calculation'] = ['pricing' => $pricing, 'snapshot' => [...$snapshot, 'manual_review_reasons' => []]];
    $draft->forceFill(['snapshot' => $draftSnapshot])->save();
    $revision = app(IssueQuotationRevision::class)->handle($quotation, $this->owner, 'fixed', $snapshot, $pricing, now()->addDays(7));
    expect($revision->status)->toBe('issued')->and($revision->lineItems)->toHaveCount(1);
    $this->seed(Phase04PermissionsSeeder::class);
    $url = '/api/v1/organisations/'.$this->organisation->public_id.'/quotations';
    $this->actingAs($this->owner, 'web');
    $this->getJson($url.'?from='.now()->subDay()->toDateString().'&search=VN-Q')
        ->assertOk()->assertJsonPath('data.0.id', $quotation->public_id);
    $this->getJson($url.'/'.$quotation->public_id.'/document')
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->getJson($url.'/'.$quotation->public_id.'/document?revision=999')->assertNotFound();
    expect(fn () => DB::transaction(fn () => $revision->forceFill(['total_minor' => 1])->save()))->toThrow(QueryException::class);
    $accept = app(AcceptQuotationRevision::class);
    $first = $accept->handle($quotation, 1, null, true);
    $second = $accept->handle($quotation, 1, null, true);
    expect($second->getKey())->toBe($first->getKey())->and($quotation->fresh()->status)->toBe('accepted');
    expect(DB::table('quotation_acceptances')->where('quotation_id', $quotation->id)->count())->toBe(1)
        ->and(DB::table('outbox_events')->where('event_type', 'QuotationAccepted.v1')->where('aggregate_id', $quotation->public_id)->count())->toBe(1);
});

it('rejects acceptance of an estimated or superseded revision', function (): void {
    $quotation = app(CreateQuotationDraft::class)->handle($this->quoteRequest, $this->owner);
    $pricing = ['currency' => 'GBP', 'subtotal_minor' => 1000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 1000,
        'manual_review_reasons' => [], 'lines' => [['code' => 'base', 'description' => 'Estimate', 'quantity' => '1', 'unit' => 'job', 'unit_rate_minor' => 1000, 'net_minor' => 1000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 1000]]];
    $snapshot = ['inventory_confirmed' => false, 'request_fingerprint' => app(QuoteRequestFingerprint::class)->make($this->quoteRequest), 'manual_review_reasons' => []];
    $draft = $quotation->revisions()->firstOrFail();
    $draftSnapshot = $draft->snapshot;
    $draftSnapshot['calculation'] = ['pricing' => $pricing, 'snapshot' => [...$snapshot, 'manual_review_reasons' => []]];
    $draft->forceFill(['snapshot' => $draftSnapshot])->save();
    app(IssueQuotationRevision::class)->handle($quotation, $this->owner, 'estimated', $snapshot, $pricing, now()->addDays(1));
    expect(fn () => app(AcceptQuotationRevision::class)->handle($quotation, 1, null, true))->toThrow(ValidationException::class);

    $issued = $quotation->fresh();
    app(ReviseQuotation::class)->handle($issued, $this->owner, 'Customer changed the move details.');
    expect(fn () => app(AcceptQuotationRevision::class)->handle($issued, 1, null, true))->toThrow(ValidationException::class);
});

it('records and accepts an audited manual price after confirmed inventory and a draft assessment', function (): void {
    $this->quoteRequest->items()->create(['source' => 'customer', 'snapshot_name' => 'Box', 'snapshot' => [], 'quantity' => 1,
        'weight_known' => false, 'measurement_source' => 'customer_reported']);
    $quotation = app(CreateQuotationDraft::class)->handle($this->quoteRequest, $this->owner);
    $revision = $quotation->revisions()->firstOrFail();
    $snapshot = $revision->snapshot;
    $snapshot['calculation'] = ['pricing' => null, 'snapshot' => ['request_fingerprint' => app(QuoteRequestFingerprint::class)->make($this->quoteRequest->fresh()->load('items')),
        'manual_review_reasons' => ['RATE_CARD_REQUIRED']], 'manual_review_reasons' => ['RATE_CARD_REQUIRED']];
    $revision->forceFill(['snapshot' => $snapshot])->save();

    $calculation = app(RecordManualQuotationPrice::class)->handle($quotation, $this->owner, 15000, 3000, 'exclusive',
        'Provider reviewed transport price', 'Reviewed the route, confirmed the listed items, and approved this manual amount.', null);
    expect($calculation['pricing']['total_minor'])->toBe(18000)
        ->and($calculation['pricing']['manual_review_reasons'])->toBe([])
        ->and($calculation['pricing']['lines'][0]['total_minor'])->toBe(18000);
    $revision = $revision->fresh();
    $issuedSnapshot = [...$revision->snapshot, ...$revision->snapshot['calculation']['snapshot']];
    app(IssueQuotationRevision::class)->handle($quotation, $this->owner, 'manual', $issuedSnapshot,
        $revision->snapshot['calculation']['pricing'], now()->addDays(7));
    $acceptance = app(AcceptQuotationRevision::class)->handle($quotation, 1, null, true);
    expect($acceptance->accepted_amount_minor)->toBe(18000)
        ->and(DB::table('audit_events')->where('action', 'quotation.manual_price.recorded')->exists())->toBeTrue();
});

it('rejects issue when the live quote request changed after the stored calculation', function (): void {
    $quotation = app(CreateQuotationDraft::class)->handle($this->quoteRequest, $this->owner);
    $pricing = ['currency' => 'GBP', 'subtotal_minor' => 1000, 'discount_minor' => 0, 'minimum_adjustment_minor' => 0,
        'tax_minor' => 0, 'total_minor' => 1000, 'rate_card_version_id' => null, 'manual_review_reasons' => [],
        'lines' => [['code' => 'base', 'description' => 'Transport', 'quantity' => '1', 'unit' => 'job', 'unit_rate_minor' => 1000,
            'net_minor' => 1000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 1000]]];
    $fingerprint = app(QuoteRequestFingerprint::class)->make($this->quoteRequest);
    $snapshot = ['inventory_confirmed' => true, 'request_fingerprint' => $fingerprint, 'manual_review_reasons' => []];
    $draft = $quotation->revisions()->firstOrFail();
    $stored = $draft->snapshot;
    $stored['calculation'] = ['pricing' => $pricing, 'snapshot' => $snapshot];
    $draft->forceFill(['snapshot' => $stored])->save();
    $this->quoteRequest->forceFill(['instructions' => 'A changed request input'])->save();

    expect(fn () => app(IssueQuotationRevision::class)->handle($quotation, $this->owner, 'fixed', $snapshot, $pricing, now()->addDay()))
        ->toThrow(ValidationException::class);
    expect($quotation->fresh()->status)->toBe('draft');
});

it('blocks quotation issuance when the provider is suspended', function (): void {
    $quotation = app(CreateQuotationDraft::class)->handle($this->quoteRequest, $this->owner);
    $this->organisation->forceFill(['status' => 'suspended'])->save();
    $pricing = ['currency' => 'GBP', 'subtotal_minor' => 1000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 1000,
        'manual_review_reasons' => [], 'lines' => [['code' => 'base', 'description' => 'Transport', 'quantity' => '1', 'unit' => 'job',
            'unit_rate_minor' => 1000, 'net_minor' => 1000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 1000]]];
    $snapshot = ['inventory_confirmed' => true, 'request_fingerprint' => app(QuoteRequestFingerprint::class)->make($this->quoteRequest), 'manual_review_reasons' => []];

    expect(fn () => app(IssueQuotationRevision::class)->handle($quotation, $this->owner, 'fixed', $snapshot, $pricing, now()->addDay()))
        ->toThrow(ValidationException::class);
    expect($quotation->fresh()->status)->toBe('draft');
});
