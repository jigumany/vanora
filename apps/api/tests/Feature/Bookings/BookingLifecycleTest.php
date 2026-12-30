<?php

use App\Domains\AccessControl\TenantContext;
use App\Domains\Bookings\Actions\ConfirmBookingSchedule;
use App\Domains\Bookings\Actions\CreateBookingFromAcceptedQuotation;
use App\Domains\Bookings\Cancellation\Actions\CancelBooking;
use App\Domains\Bookings\Changes\Actions\AcceptBookingChangeOrder;
use App\Domains\Bookings\Changes\Actions\IssueBookingChangeOrder;
use App\Domains\Bookings\Scheduling\Actions\AcceptBookingReschedule;
use App\Domains\Bookings\Scheduling\Actions\ProposeBookingReschedule;
use App\Domains\Bookings\Scheduling\Actions\RequestBookingReschedule;
use App\Domains\Bookings\Scheduling\EstimateOperationalDuration;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Payments\Actions\RecordFinancialEntry;
use App\Domains\Quotations\Actions\AcceptQuotationRevision;
use App\Domains\Quotations\Actions\CreateQuotationDraft;
use App\Domains\Quotations\Actions\IssueQuotationRevision;
use App\Domains\Quotations\QuoteRequestFingerprint;
use App\Models\OrganisationMembership;
use App\Models\QuoteRequest;
use App\Models\TransportService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
    $this->providerUser = User::factory()->create(['email_verified_at' => now()]);
    $this->provider = app(RegisterOrganisation::class)->handle($this->providerUser, ['name' => 'Booking Provider', 'slug' => 'booking-provider', 'type' => 'transport_company'], null);
    $this->provider->forceFill(['status' => 'active', 'verification_status' => 'approved'])->save();
    $service = TransportService::factory()->create();
    $this->request = QuoteRequest::query()->create([
        'provider_organisation_id' => $this->provider->getKey(), 'contact_name' => 'Move Customer', 'contact_email' => 'move-customer@example.test',
        'channel' => 'direct', 'transport_service_id' => $service->getKey(),
        'journey' => ['collection' => ['postcode' => 'M1 1AE'], 'delivery' => ['postcode' => 'M2 2AE']],
        'collection_access' => [], 'delivery_access' => [], 'status' => 'submitted', 'inventory_confirmed' => true, 'contact_verified_at' => now(),
    ]);
    $quotation = app(CreateQuotationDraft::class)->handle($this->request, $this->providerUser);
    $pricing = ['currency' => 'GBP', 'subtotal_minor' => 12500, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 12500,
        'rate_card_version_id' => null, 'manual_review_reasons' => [], 'lines' => [[
            'code' => 'base', 'description' => 'Transport', 'quantity' => '1', 'unit' => 'job', 'unit_rate_minor' => 12500,
            'net_minor' => 12500, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 12500,
        ]]];
    $snapshot = ['inventory_confirmed' => true, 'request_fingerprint' => app(QuoteRequestFingerprint::class)->make($this->request), 'manual_review_reasons' => []];
    $draft = $quotation->revisions()->firstOrFail();
    $draftSnapshot = $draft->snapshot;
    $draftSnapshot['calculation'] = ['pricing' => $pricing, 'snapshot' => $snapshot];
    $draft->forceFill(['snapshot' => $draftSnapshot])->save();
    app(IssueQuotationRevision::class)->handle($quotation, $this->providerUser, 'fixed', $snapshot, $pricing, now()->addDays(3));
    app(AcceptQuotationRevision::class)->handle($quotation, 1, null, true);
    $this->quotation = $quotation->fresh();
});

it('requires the guest email to be verified when creating a booking', function (): void {
    $this->request->forceFill(['contact_verified_at' => null])->save();

    expect(fn () => app(CreateBookingFromAcceptedQuotation::class)->handle($this->quotation, null, true))
        ->toThrow(ValidationException::class);
});

it('creates one idempotent booking with immutable agreement, contacts and ordered stops', function (): void {
    $create = app(CreateBookingFromAcceptedQuotation::class);
    $booking = $create->handle($this->quotation, null, true, null, ['collection' => ['name' => 'Seller', 'telephone' => '+441234567890']]);
    $retry = $create->handle($this->quotation, null, true);

    expect($retry->getKey())->toBe($booking->getKey())
        ->and($booking->booking_reference)->toStartWith('VN-B-')
        ->and($booking->total_minor)->toBe(12500)
        ->and($booking->contacts)->toHaveCount(2)
        ->and($booking->contacts->firstWhere('role', 'collection')->name)->toBe('Seller')
        ->and($booking->stops->pluck('type')->all())->toBe(['collection', 'delivery'])
        ->and(DB::table('outbox_events')->where('event_type', 'BookingCreated.v1')->where('aggregate_id', $booking->public_id)->count())->toBe(1);

    expect(fn () => DB::table('bookings')->where('id', $booking->getKey())->update(['total_minor' => 1]))->toThrow(QueryException::class);
});

it('records idempotent external payment and derives an accurate remaining balance', function (): void {
    $booking = app(CreateBookingFromAcceptedQuotation::class)->handle($this->quotation, null, true);
    $action = app(RecordFinancialEntry::class);
    $record = ['kind' => 'payment', 'amount_minor' => 5000, 'currency' => 'GBP', 'method' => 'bank_transfer', 'idempotency_key' => 'bank-ref-abc-1', 'reason' => 'Bank transfer received', 'occurred_at' => now()->utc()->toISOString()];
    $first = $action->handle($this->provider->getKey(), $booking->public_id, $this->providerUser->getKey(), $record);
    $again = $action->handle($this->provider->getKey(), $booking->public_id, $this->providerUser->getKey(), $record);

    expect($again['public_id'])->toBe($first['public_id'])
        ->and(DB::table('booking_financial_entries')->where('booking_id', $booking->getKey())->count())->toBe(1)
        ->and($booking->fresh()->payment_status)->toBe('partially_paid');

    expect((int) DB::table('booking_financial_entries')->where('booking_id', $booking->getKey())->sum('amount_minor'))->toBe(5000);
});

it('requires customer approval before a provider schedule change is applied', function (): void {
    $booking = app(CreateBookingFromAcceptedQuotation::class)->handle($this->quotation, null, true);
    $membership = OrganisationMembership::query()->where('organisation_id', $this->provider->getKey())->where('user_id', $this->providerUser->getKey())->firstOrFail();
    $context = new TenantContext($this->provider, $this->providerUser, $membership);
    $initialStart = CarbonImmutable::now('UTC')->addDays(5)->startOfHour();
    $schedule = app(ConfirmBookingSchedule::class);
    $confirmed = $schedule->handle($context, $booking->public_id, $initialStart, $initialStart, 180, 60, null, null);

    $proposedStart = $initialStart->addDay();
    $request = app(RequestBookingReschedule::class)->handle($booking->public_id, null, $proposedStart->toISOString(), 'Customer requested a later collection.');
    app(ProposeBookingReschedule::class)->handle($this->provider->getKey(), $booking->public_id, $request['public_id'], $this->providerUser->getKey(), $proposedStart->toISOString(), 180);
    app(AcceptBookingReschedule::class)->handle($booking->public_id, $request['public_id'], null);
    $rescheduled = $schedule->handle($context, $booking->public_id, $proposedStart, $proposedStart, 180, 60, null, null);

    expect($confirmed->status)->toBe('confirmed')
        ->and($rescheduled->confirmed_start_at?->equalTo($proposedStart))->toBeTrue()
        ->and(DB::table('booking_schedule_changes')->where('public_id', $request['public_id'])->value('status'))->toBe('confirmed')
        ->and(DB::table('booking_status_history')->where('booking_id', $booking->getKey())->where('reason', 'Rescheduled')->exists())->toBeTrue();
});

it('accepts a commercial change order once and preserves the new booking total', function (): void {
    $booking = app(CreateBookingFromAcceptedQuotation::class)->handle($this->quotation, null, true);
    $proposal = app(IssueBookingChangeOrder::class)->handle($this->provider->getKey(), $booking->public_id, $this->providerUser->getKey(), [
        'reason' => 'Additional handling requested by the customer.', 'scope_changes' => ['handling' => 'two person lift'],
        'adjustment_minor' => 2500, 'tax_adjustment_minor' => 0, 'expires_at' => now()->addDays(3),
    ]);
    $accept = app(AcceptBookingChangeOrder::class);
    $first = $accept->handle($booking->public_id, $proposal['public_id'], null, true);
    $retry = $accept->handle($booking->public_id, $proposal['public_id'], null, true);

    expect($first['status'])->toBe('accepted')
        ->and($retry['status'])->toBe('accepted')
        ->and((int) $booking->fresh()->current_total_minor)->toBe(15000)
        ->and(DB::table('booking_change_orders')->where('booking_id', $booking->getKey())->count())->toBe(1);
});

it('rejects another customer and refuses duration estimation without a route time', function (): void {
    $booking = app(CreateBookingFromAcceptedQuotation::class)->handle($this->quotation, null, true);
    $otherCustomer = User::factory()->create(['email_verified_at' => now()]);
    expect(fn () => app(CreateBookingFromAcceptedQuotation::class)->handle($this->quotation, $otherCustomer->getKey(), false))
        ->toThrow(ValidationException::class);

    $estimate = app(EstimateOperationalDuration::class)->handle(now()->toImmutable(), [
        'approach_seconds' => 900, 'loading_seconds' => 1800, 'loaded_journey_seconds' => null,
        'unloading_seconds' => 1800, 'return_journey_seconds' => null, 'access_seconds' => 0, 'buffer_seconds' => 900,
    ]);
    expect($booking->exists)->toBeTrue()
        ->and($estimate['estimated'])->toBeFalse()
        ->and($estimate['reservation_duration_seconds'])->toBeNull()
        ->and($estimate['manual_review_reasons'])->toContain('LOADED_JOURNEY_SECONDS_REQUIRED');
});

it('tracks refund pending and refunded states after cancelling a paid booking', function (): void {
    $booking = app(CreateBookingFromAcceptedQuotation::class)->handle($this->quotation, null, true);
    $payment = app(RecordFinancialEntry::class)->handle($this->provider->getKey(), $booking->public_id, $this->providerUser->getKey(), [
        'kind' => 'payment', 'amount_minor' => 12500, 'currency' => 'GBP', 'method' => 'bank_transfer',
        'idempotency_key' => 'cancel-payment-1', 'reason' => 'Payment received', 'occurred_at' => now()->utc()->toISOString(),
    ]);
    app(CancelBooking::class)->handle($booking->public_id, $this->providerUser->getKey(), 'provider', 'Provider cancelled before collection', null, $this->provider->getKey());
    $obligation = DB::table('booking_financial_entries')->where('booking_id', $booking->getKey())->where('kind', 'refund_obligation')->firstOrFail();
    expect($booking->fresh()->payment_status)->toBe('refund_pending');

    app(RecordFinancialEntry::class)->handle($this->provider->getKey(), $booking->public_id, $this->providerUser->getKey(), [
        'kind' => 'refund_paid', 'amount_minor' => 12500, 'currency' => 'GBP', 'related_entry_id' => $obligation->public_id,
        'idempotency_key' => 'cancel-refund-1', 'reason' => 'Refund transferred', 'occurred_at' => now()->utc()->toISOString(),
    ]);
    expect($booking->fresh()->payment_status)->toBe('refunded')
        ->and(DB::table('booking_financial_entries')->where('public_id', $payment['public_id'])->exists())->toBeTrue();
});
