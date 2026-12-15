<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Resources\Inventory\QuoteRequestResource;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GuestQuoteRequestController
{
    public function show(Request $request): JsonResponse
    {
        $entry = $request->attributes->get(QuoteRequest::class);
        abort_unless($entry instanceof QuoteRequest, 404);

        return (new QuoteRequestResource($entry->load(['items', 'transportService'])))->response()
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }
}
