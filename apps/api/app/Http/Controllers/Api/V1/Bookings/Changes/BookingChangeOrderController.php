<?php

namespace App\Http\Controllers\Api\V1\Bookings\Changes;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Bookings\Changes\Actions\AcceptBookingChangeOrder;
use App\Domains\Bookings\Changes\Actions\IssueBookingChangeOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\Changes\IssueBookingChangeOrderRequest;
use App\Models\Booking;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingChangeOrderController extends Controller
{
    public function issue(IssueBookingChangeOrderRequest $request, string $organisation, string $booking, OperationalPermissions $permissions, IssueBookingChangeOrder $issue): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.manage'), 403);
        $entry = $issue->handle($context->organisation->getKey(), $booking, $context->user->getKey(), $request->validated(), $request->attributes->get('request_id'));

        return response()->json(['data' => $entry], 201)->header('Cache-Control', 'private, no-store');
    }

    public function accept(Request $request, string $booking, string $changeOrder, AcceptBookingChangeOrder $accept): JsonResponse
    {
        $entry = $accept->handle($booking, $changeOrder, (int) $request->user()->getKey(), false, $request->attributes->get('request_id'));

        return response()->json(['data' => $entry])->header('Cache-Control', 'private, no-store');
    }

    public function acceptGuest(Request $request, string $requestId, string $booking, string $changeOrder, AcceptBookingChangeOrder $accept): JsonResponse
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);
        abort_unless(Booking::query()->where('public_id', $booking)->where('quote_request_id', $quoteRequest->getKey())->whereNull('customer_user_id')->exists(), 404);
        $entry = $accept->handle($booking, $changeOrder, null, true, $request->attributes->get('request_id'));

        return response()->json(['data' => $entry])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function index(Request $request, string $organisation, string $booking, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.view'), 403);
        $entry = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->firstOrFail();

        return response()->json(['data' => DB::table('booking_change_orders')->where('organisation_id', $context->organisation->getKey())->where('booking_id', $entry->getKey())->orderBy('revision')->get()])->header('Cache-Control', 'private, no-store');
    }

    private function context(Request $request): TenantContext
    { /** @var TenantContext */ return $request->attributes->get(TenantContext::class);
    }
}
