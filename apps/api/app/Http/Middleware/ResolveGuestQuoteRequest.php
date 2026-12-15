<?php

namespace App\Http\Middleware;

use App\Models\QuoteRequest;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveGuestQuoteRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $credential = $request->bearerToken();
        $quote = QuoteRequest::query()->where('public_id', $request->route('request'))
            ->where('guest_credential_hash', hash('sha256', (string) $credential))
            ->where('guest_expires_at', '>', now())->whereNotNull('contact_verified_at')->first();
        abort_unless($quote !== null, 404);
        $request->attributes->set(QuoteRequest::class, $quote);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
