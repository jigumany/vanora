<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ClaimQuoteRequestController
{
    public function __invoke(Request $request, string $requestId, RecordAuditEvent $audit): JsonResponse
    {
        $quote = $request->attributes->get(QuoteRequest::class);
        $user = $request->user();
        abort_unless($quote instanceof QuoteRequest && $quote->public_id === $requestId && $user?->hasVerifiedEmail(), 404);
        if (mb_strtolower($quote->contact_email) !== mb_strtolower($user->email)) {
            throw ValidationException::withMessages(['account' => 'The verified account email must match the quote request contact.']);
        }
        DB::transaction(function () use ($quote, $user, $audit, $request): void {
            $locked = QuoteRequest::query()->whereKey($quote->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->customer_user_id !== null && (int) $locked->customer_user_id !== (int) $user->getKey()) {
                abort(404);
            }
            if ($locked->customer_user_id === null) {
                $locked->forceFill(['customer_user_id' => $user->getKey(), 'guest_credential_hash' => null,
                    'guest_expires_at' => null, 'contact_verification_code_hash' => null, 'contact_verification_expires_at' => null])->save();
                DB::table('bookings')->where('quote_request_id', $locked->getKey())->whereNull('customer_user_id')->update(['customer_user_id' => $user->getKey(), 'updated_at' => now()]);
                $audit->handle($locked->provider_organisation_id, $user->getKey(), 'quote_request.account.claimed', 'quote_request', $locked->public_id,
                    ['customer_user_id' => null], ['customer_user_id' => $user->getKey(), 'guest_access_revoked' => true], $request->attributes->get('request_id'));
            }
        });

        return response()->json(['data' => ['request_id' => $quote->public_id, 'account_linked' => true]])
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
