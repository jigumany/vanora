<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Mail\QuoteRequestVerificationMail;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class VerifyQuoteRequestContactController
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['request_id' => 'required|string|size:26', 'credential' => 'required|string|min:64|max:128', 'code' => 'required|string|size:6']);
        DB::transaction(function () use ($data): void {
            $quote = QuoteRequest::query()->where('public_id', $data['request_id'])
                ->where('guest_credential_hash', hash('sha256', $data['credential']))
                ->where('guest_expires_at', '>', now())->where('contact_verification_expires_at', '>', now())
                ->whereNull('contact_verified_at')->lockForUpdate()->first();
            abort_unless($quote !== null, 404);
            abort_unless(hash_equals((string) $quote->contact_verification_code_hash, hash('sha256', $data['code'])), 422);
            $quote->forceFill(['contact_verified_at' => now(), 'contact_verification_code_hash' => null,
                'contact_verification_expires_at' => null])->save();
        });

        return response()->json(['verified' => true])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function resend(Request $request): JsonResponse
    {
        $data = $request->validate([
            'request_id' => ['required', 'string', 'size:26'],
            'credential' => ['required', 'string', 'min:64', 'max:128'],
        ]);
        $code = (string) random_int(100000, 999999);
        $quote = DB::transaction(function () use ($data, $code): ?QuoteRequest {
            $quote = QuoteRequest::query()->where('public_id', $data['request_id'])
                ->where('guest_credential_hash', hash('sha256', $data['credential']))
                ->where('guest_expires_at', '>', now())->whereNull('contact_verified_at')
                ->lockForUpdate()->first();
            if (! $quote) {
                return null;
            }
            $quote->forceFill([
                'contact_verification_code_hash' => hash('sha256', $code),
                'contact_verification_expires_at' => now()->addMinutes(30),
            ])->save();

            return $quote;
        });

        // Deliberately identical response for unknown, expired, or already verified requests.
        if ($quote !== null) {
            try {
                Mail::to($quote->contact_email)->queue(new QuoteRequestVerificationMail($code,
                    $quote->channel === 'direct' ? null : $data['credential']));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return response()->json(['message' => 'If the request can be verified, a new code has been sent.'])
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
