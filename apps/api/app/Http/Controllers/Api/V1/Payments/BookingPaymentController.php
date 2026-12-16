<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Payments\Actions\RecordFinancialEntry;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\FinancialEntryRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingPaymentController extends Controller
{
    public function index(Request $request, string $organisation, string $booking, OperationalPermissions $permissions): JsonResponse
    {
        $ctx = $this->ctx($request);
        abort_unless($permissions->organisation($ctx->user, $ctx, 'organisation.payments.view'), 403);
        $b = DB::table('bookings')->where('provider_organisation_id', $ctx->organisation->id)->where('public_id', $booking)->first();
        abort_unless($b !== null, 404);
        $entries = DB::table('booking_financial_entries')->where('organisation_id', $ctx->organisation->id)->where('booking_id', $b->id)->orderBy('id')->get();
        $paid = (int) $entries->where('kind', 'payment')->where('status', 'confirmed')->sum('amount_minor');
        $corrected = (int) $entries->where('kind', 'correction')->where('status', 'confirmed')->sum('amount_minor');
        $refunded = (int) $entries->where('kind', 'refund_paid')->where('status', 'confirmed')->sum('amount_minor');
        $obligations = $entries->where('kind', 'refund_obligation')->where('status', 'pending');
        $pendingRefund = 0;
        foreach ($obligations as $obligation) {
            $paidAgainst = (int) $entries->where('kind', 'refund_paid')->where('related_entry_id', $obligation->id)->where('status', 'confirmed')->sum('amount_minor');
            $pendingRefund += max(0, (int) $obligation->amount_minor - $paidAgainst);
        }$net = max(0, $paid - $corrected - $refunded);

        return response()->json(['data' => $entries, 'current_total_minor' => $b->current_total_minor, 'confirmed_payments_minor' => $paid, 'confirmed_refunds_minor' => $refunded, 'pending_refund_obligations_minor' => $pendingRefund, 'outstanding_balance_minor' => max(0, $b->current_total_minor - $net), 'customer_credit_minor' => max(0, $net - $b->current_total_minor), 'currency' => $b->currency]);
    }

    public function store(FinancialEntryRequest $request, string $organisation, string $booking, OperationalPermissions $permissions, RecordFinancialEntry $record): JsonResponse
    {
        $ctx = $this->ctx($request);
        abort_unless($permissions->organisation($ctx->user, $ctx, 'organisation.payments.manage'), 403);
        $entry = $record->handle($ctx->organisation->id, $booking, $ctx->user->id, $request->validated(), $request->attributes->get('request_id'));

        return response()->json(['data' => $entry], 201);
    }

    private function ctx(Request $request): TenantContext
    {
        return $request->attributes->get(TenantContext::class);
    }
}
