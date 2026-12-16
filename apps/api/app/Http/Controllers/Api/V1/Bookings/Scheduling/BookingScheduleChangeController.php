<?php

namespace App\Http\Controllers\Api\V1\Bookings\Scheduling;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Bookings\Scheduling\Actions\AcceptBookingReschedule;
use App\Domains\Bookings\Scheduling\Actions\ProposeBookingReschedule;
use App\Domains\Bookings\Scheduling\Actions\RequestBookingReschedule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\Scheduling\ProposeBookingRescheduleRequest;
use App\Http\Requests\Bookings\Scheduling\RequestBookingRescheduleRequest;
use App\Models\Booking;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingScheduleChangeController extends Controller
{
    public function customerRequest(RequestBookingRescheduleRequest $request, string $booking, RequestBookingReschedule $action): JsonResponse
    {
        abort_unless(Booking::query()->where('public_id', $booking)->where('customer_user_id', $request->user()->getKey())->exists(), 404);
        $entry = $action->handle($booking, (int) $request->user()->getKey(), $request->validated('requested_start_at'), $request->validated('reason'), $request->attributes->get('request_id'));

        return response()->json(['data' => $entry], 201)->header('Cache-Control', 'private, no-store');
    }

    public function guestRequest(RequestBookingRescheduleRequest $request, string $requestId, string $booking, RequestBookingReschedule $action): JsonResponse
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId && Booking::query()->where('public_id', $booking)->where('quote_request_id', $quoteRequest->getKey())->whereNull('customer_user_id')->exists(), 404);
        $entry = $action->handle($booking, null, $request->validated('requested_start_at'), $request->validated('reason'), $request->attributes->get('request_id'));

        return response()->json(['data' => $entry], 201)->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function propose(ProposeBookingRescheduleRequest $request, string $organisation, string $booking, string $scheduleChange, OperationalPermissions $permissions, ProposeBookingReschedule $action): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.manage'), 403);
        $entry = $action->handle($context->organisation->getKey(), $booking, $scheduleChange, $context->user->getKey(), $request->validated('proposed_start_at'), $request->integer('duration_minutes'), $request->attributes->get('request_id'));

        return response()->json(['data' => $entry])->header('Cache-Control', 'private, no-store');
    }

    public function customerAccept(Request $request, string $booking, string $scheduleChange, AcceptBookingReschedule $action): JsonResponse
    {
        $entry = $action->handle($booking, $scheduleChange, (int) $request->user()->getKey(), $request->attributes->get('request_id'));

        return response()->json(['data' => $entry])->header('Cache-Control', 'private, no-store');
    }

    public function guestAccept(Request $request, string $requestId, string $booking, string $scheduleChange, AcceptBookingReschedule $action): JsonResponse
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId && Booking::query()->where('public_id', $booking)->where('quote_request_id', $quoteRequest->getKey())->whereNull('customer_user_id')->exists(), 404);
        $entry = $action->handle($booking, $scheduleChange, null, $request->attributes->get('request_id'));

        return response()->json(['data' => $entry])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function index(Request $request, string $organisation, string $booking, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.view'), 403);
        $entry = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->firstOrFail();

        return response()->json(['data' => DB::table('booking_schedule_changes')->where('organisation_id', $context->organisation->getKey())->where('booking_id', $entry->getKey())->orderByDesc('id')->get()])->header('Cache-Control', 'private, no-store');
    }

    private function context(Request $request): TenantContext
    { /** @var TenantContext */ return $request->attributes->get(TenantContext::class);
    }
}
