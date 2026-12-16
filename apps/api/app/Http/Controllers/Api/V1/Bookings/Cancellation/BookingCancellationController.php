<?php

namespace App\Http\Controllers\Api\V1\Bookings\Cancellation;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Bookings\Cancellation\Actions\CancelBooking;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\Cancellation\CancelBookingRequest;
use App\Models\Booking;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingCancellationController extends Controller
{
    public function customer(CancelBookingRequest $request, string $booking, CancelBooking $cancel): JsonResponse
    {
        abort_unless(Booking::query()->where('public_id', $booking)->where('customer_user_id', $request->user()->getKey())->exists(), 404);
        $entry = $cancel->handle($booking, (int) $request->user()->getKey(), 'customer', $request->validated('reason'), $request->attributes->get('request_id'));

        return response()->json(['data' => ['id' => $entry->public_id, 'status' => 'cancelled', 'charge_minor' => $entry->cancellation_charge_minor, 'policy_basis' => $entry->policy_basis]])->header('Cache-Control', 'private, no-store');
    }

    public function guest(CancelBookingRequest $request, string $requestId, string $booking, CancelBooking $cancel): JsonResponse
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId && Booking::query()->where('public_id', $booking)->where('quote_request_id', $quoteRequest->getKey())->whereNull('customer_user_id')->exists(), 404);
        $entry = $cancel->handle($booking, null, 'customer', $request->validated('reason'), $request->attributes->get('request_id'));

        return response()->json(['data' => ['id' => $entry->public_id, 'status' => 'cancelled', 'charge_minor' => $entry->cancellation_charge_minor, 'policy_basis' => $entry->policy_basis]])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function provider(CancelBookingRequest $request, string $organisation, string $booking, OperationalPermissions $permissions, CancelBooking $cancel): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.manage'), 403);
        $entry = $cancel->handle($booking, $context->user->getKey(), 'provider', $request->validated('reason'), $request->attributes->get('request_id'), $context->organisation->getKey());

        return response()->json(['data' => ['id' => $entry->public_id, 'status' => 'cancelled', 'charge_minor' => $entry->cancellation_charge_minor, 'policy_basis' => $entry->policy_basis]])->header('Cache-Control', 'private, no-store');
    }

    private function context(Request $request): TenantContext
    { /** @var TenantContext */ return $request->attributes->get(TenantContext::class);
    }
}
