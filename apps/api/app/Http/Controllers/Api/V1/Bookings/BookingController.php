<?php

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Bookings\Actions\ConfirmBookingSchedule;
use App\Domains\Bookings\Actions\CreateBookingFromAcceptedQuotation;
use App\Domains\Bookings\Scheduling\EstimateOperationalDuration;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\ConfirmBookingScheduleRequest;
use App\Http\Requests\Bookings\CreateBookingRequest;
use App\Http\Requests\Bookings\Scheduling\EstimateOperationalDurationRequest;
use App\Models\Booking;
use App\Models\Quotation;
use App\Models\QuoteRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    public function create(CreateBookingRequest $request, string $quotation, CreateBookingFromAcceptedQuotation $create): JsonResponse
    {
        $entry = Quotation::query()->where('public_id', $quotation)->whereHas('quoteRequest', fn ($query) => $query->where('customer_user_id', $request->user()->getKey()))->firstOrFail();
        $booking = $create->handle($entry, (int) $request->user()->getKey(), false, $request->attributes->get('request_id'), $request->validated('contacts', []));

        return response()->json(['data' => $this->customerView($booking)], 201)->header('Cache-Control', 'private, no-store');
    }

    public function createGuest(CreateBookingRequest $request, string $requestId, string $quotation, CreateBookingFromAcceptedQuotation $create): JsonResponse
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);
        $entry = Quotation::query()->where('public_id', $quotation)->where('quote_request_id', $quoteRequest->getKey())->where('provider_organisation_id', $quoteRequest->provider_organisation_id)->firstOrFail();
        $booking = $create->handle($entry, null, true, $request->attributes->get('request_id'), $request->validated('contacts', []));

        return response()->json(['data' => $this->customerView($booking)], 201)->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function guestShow(Request $request, string $requestId): JsonResponse
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);
        $entry = Booking::query()->where('quote_request_id', $quoteRequest->getKey())->whereNull('customer_user_id')->with(['stops', 'contacts', 'provider', 'fulfilmentEvents'])->firstOrFail();

        return response()->json(['data' => $this->customerView($entry) + ['change_orders' => $this->customerChangeOrders(DB::table('booking_change_orders')->where('booking_id', $entry->getKey())->whereIn('status', ['issued', 'accepted'])->orderBy('revision')->get())]])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function customerIndex(Request $request): JsonResponse
    {
        $rows = Booking::query()->where('customer_user_id', $request->user()->getKey())->with(['stops', 'contacts', 'provider', 'fulfilmentEvents'])->orderByDesc('created_at')->paginate(20);

        $changeOrders = DB::table('booking_change_orders')->whereIn('booking_id', $rows->getCollection()->pluck('id'))->whereIn('status', ['issued', 'accepted'])->orderBy('revision')->get()->groupBy('booking_id');

        return response()->json(['data' => $rows->getCollection()->map(fn (Booking $booking): array => $this->customerView($booking) + ['change_orders' => $this->customerChangeOrders($changeOrders->get($booking->getKey(), collect()))])->values(), 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'per_page' => $rows->perPage(), 'total' => $rows->total()]])->header('Cache-Control', 'private, no-store');
    }

    public function customerShow(Request $request, string $booking): JsonResponse
    {
        $entry = Booking::query()->where('public_id', $booking)->where('customer_user_id', $request->user()->getKey())->with(['stops', 'contacts', 'provider', 'fulfilmentEvents'])->firstOrFail();

        return response()->json(['data' => $this->customerView($entry) + ['change_orders' => $this->customerChangeOrders(DB::table('booking_change_orders')->where('booking_id', $entry->getKey())->whereIn('status', ['issued', 'accepted'])->orderBy('revision')->get())]])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.view'), 403);
        $rows = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->with(['stops', 'contacts'])->orderByDesc('created_at')->paginate(30);

        return response()->json(['data' => $rows->getCollection()->map(fn (Booking $booking): array => $this->providerView($booking))->values(), 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'per_page' => $rows->perPage(), 'total' => $rows->total()]])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $organisation, string $booking, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.view'), 403);
        $entry = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->with(['stops', 'contacts', 'statusHistory'])->firstOrFail();

        return response()->json(['data' => $this->providerView($entry)])->header('Cache-Control', 'private, no-store');
    }

    public function schedule(ConfirmBookingScheduleRequest $request, string $organisation, string $booking, OperationalPermissions $permissions, ConfirmBookingSchedule $schedule): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.manage'), 403);
        $entry = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->firstOrFail();
        $updated = $schedule->handle($context, $booking, CarbonImmutable::parse($request->validated('confirmed_start_at'))->utc(), CarbonImmutable::parse($request->validated('operational_start_at'))->utc(), $request->integer('duration_minutes'), $request->integer('collection_window_minutes'), $request->validated('estimated_delivery_start_at') ? CarbonImmutable::parse($request->validated('estimated_delivery_start_at'))->utc() : null, $request->validated('estimated_delivery_end_at') ? CarbonImmutable::parse($request->validated('estimated_delivery_end_at'))->utc() : null, $request->attributes->get('request_id'));

        return response()->json(['data' => $this->providerView($updated->load(['stops', 'contacts']))])->header('Cache-Control', 'private, no-store');
    }

    public function estimateDuration(EstimateOperationalDurationRequest $request, string $organisation, string $booking, OperationalPermissions $permissions, EstimateOperationalDuration $estimate): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.manage'), 403);
        $entry = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->firstOrFail();
        $inputs = $request->validated();
        $snapshot = $entry->snapshot['quotation_snapshot'] ?? [];
        $routeSeconds = $snapshot['route']['duration_seconds'] ?? null;
        $result = $estimate->handle(CarbonImmutable::parse($inputs['operational_start_at']), [
            'approach_seconds' => $inputs['approach_seconds'], 'loading_seconds' => $inputs['loading_seconds'],
            'loaded_journey_seconds' => $routeSeconds ?? ($inputs['loaded_journey_seconds'] ?? null), 'unloading_seconds' => $inputs['unloading_seconds'],
            'return_journey_seconds' => $inputs['return_journey_seconds'] ?? null, 'access_seconds' => $inputs['access_seconds'] ?? 0,
            'buffer_seconds' => $inputs['buffer_seconds'] ?? (int) config('bookings.operational_buffer_seconds', 900),
        ]);

        return response()->json(['data' => $result])->header('Cache-Control', 'private, no-store');
    }

    public function dispatchIndex(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.dispatch.view'), 403);
        $rows = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->whereIn('status', ['awaiting_confirmation', 'confirmed', 'in_progress'])->with('stops')->orderByRaw('confirmed_start_at NULLS FIRST')->orderBy('requested_start_at')->paginate(50);

        return response()->json(['data' => $rows->getCollection()->map(fn (Booking $item): array => $this->providerView($item))->values(), 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'per_page' => $rows->perPage(), 'total' => $rows->total()]])->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string,mixed> */
    private function customerView(Booking $booking): array
    {
        $receipts = DB::table('booking_financial_entries')->where('organisation_id', $booking->provider_organisation_id)->where('booking_id', $booking->getKey())
            ->where('kind', 'payment')->where('status', 'confirmed')->orderBy('occurred_at')->get(['public_id as id', 'amount_minor', 'currency', 'occurred_at']);
        $milestones = [['status' => 'booking_requested', 'occurred_at' => $booking->created_at]];
        if ($booking->confirmed_at !== null) {
            $milestones[] = ['status' => 'booking_confirmed', 'occurred_at' => $booking->confirmed_at];
        }
        foreach ($booking->fulfilmentEvents as $event) {
            $milestones[] = ['status' => $event->event_type, 'occurred_at' => $event->occurred_at];
        }
        usort($milestones, fn (array $left, array $right): int => strtotime((string) $left['occurred_at']) <=> strtotime((string) $right['occurred_at']));

        return ['id' => $booking->public_id, 'reference' => $booking->booking_reference, 'provider_name' => $booking->provider->name,
            'status' => $booking->status, 'fulfilment_status' => $booking->fulfilment_status, 'payment_status' => $booking->payment_status, 'currency' => $booking->currency, 'total_minor' => $booking->current_total_minor, 'original_total_minor' => $booking->total_minor, 'receipts' => $receipts, 'milestones' => $milestones, 'timezone' => $booking->snapshot['provider']['timezone'] ?? 'Europe/London', 'requested_start' => $booking->requested_start_at, 'requested_end' => $booking->requested_end_at, 'confirmed_start' => $booking->confirmed_start_at, 'confirmed_end' => $booking->confirmed_end_at, 'estimated_delivery_start' => $booking->estimated_delivery_start_at, 'estimated_delivery_end' => $booking->estimated_delivery_end_at, 'actual_collection_at' => $booking->actual_collection_at, 'actual_delivery_at' => $booking->actual_delivery_at, 'stops' => $booking->stops->map(function ($stop) use ($booking): array {
                $contact = $booking->contacts->firstWhere('role', $stop->type);

                return ['type' => $stop->type, 'location' => $stop->location_snapshot, 'instructions' => $stop->instructions, 'requested_at' => $stop->requested_at, 'contact' => $contact ? ['name' => $contact->name, 'telephone' => $contact->telephone, 'email' => $contact->email] : null];
            })->values(), 'created_at' => $booking->created_at];
    }

    /** @return array<string,mixed> */
    private function providerView(Booking $booking): array
    {
        return $this->customerView($booking) + ['allocation_status' => $booking->allocation_status, 'payment_status' => $booking->payment_status, 'customer' => $booking->snapshot['customer'] ?? null, 'customer_name' => $booking->snapshot['customer']['name'] ?? null, 'service' => $booking->snapshot['service'] ?? null, 'contacts' => $booking->contacts->map(fn ($contact): array => ['role' => $contact->role, 'name' => $contact->name, 'telephone' => $contact->telephone, 'email' => $contact->email, 'instructions' => $contact->instructions]), 'snapshot' => $booking->snapshot];
    }

    private function context(Request $request): TenantContext
    { /** @var TenantContext */ return $request->attributes->get(TenantContext::class);
    }

    /** @param Collection<int,\stdClass> $orders @return list<array<string,mixed>> */
    private function customerChangeOrders(Collection $orders): array
    {
        return $orders->map(fn (\stdClass $order): array => ['id' => $order->public_id, 'revision' => $order->revision, 'status' => $order->status, 'reason' => $order->reason, 'scope_changes' => is_string($order->scope_changes) ? json_decode($order->scope_changes, true, flags: JSON_THROW_ON_ERROR) : $order->scope_changes, 'adjustment_minor' => $order->adjustment_minor, 'tax_adjustment_minor' => $order->tax_adjustment_minor, 'revised_total_minor' => $order->revised_total_minor, 'currency' => $order->currency, 'expires_at' => $order->expires_at])->values()->all();
    }
}
