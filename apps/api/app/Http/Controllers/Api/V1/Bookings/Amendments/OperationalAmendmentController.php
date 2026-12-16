<?php

namespace App\Http\Controllers\Api\V1\Bookings\Amendments;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Bookings\Amendments\Actions\ApplyOperationalAmendment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\Amendments\OperationalAmendmentRequest;
use App\Models\Booking;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperationalAmendmentController extends Controller
{
    public function customer(OperationalAmendmentRequest $request, string $booking, ApplyOperationalAmendment $apply): JsonResponse
    {
        abort_unless(Booking::query()->where('public_id', $booking)->where('customer_user_id', $request->user()->getKey())->exists(), 404);

        return response()->json(['data' => $apply->handle($booking, $request->user()->getKey(), $request->validated(), correlationId: $request->attributes->get('request_id'))])->header('Cache-Control', 'private, no-store');
    }

    public function guest(OperationalAmendmentRequest $request, string $requestId, string $booking, ApplyOperationalAmendment $apply): JsonResponse
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId && Booking::query()->where('public_id', $booking)->where('quote_request_id', $quoteRequest->getKey())->whereNull('customer_user_id')->exists(), 404);

        return response()->json(['data' => $apply->handle($booking, null, $request->validated(), correlationId: $request->attributes->get('request_id'))])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function provider(OperationalAmendmentRequest $request, string $organisation, string $booking, OperationalPermissions $permissions, ApplyOperationalAmendment $apply): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.bookings.manage'), 403);

        return response()->json(['data' => $apply->handle($booking, $context->user->getKey(), $request->validated(), $context->organisation->getKey(), $request->attributes->get('request_id'))])->header('Cache-Control', 'private, no-store');
    }

    private function context(Request $request): TenantContext
    { /** @var TenantContext */ return $request->attributes->get(TenantContext::class);
    }
}
