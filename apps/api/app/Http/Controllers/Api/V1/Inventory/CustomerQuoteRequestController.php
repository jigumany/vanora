<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Resources\Inventory\QuoteRequestResource;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CustomerQuoteRequestController
{
    public function show(Request $request): JsonResponse
    {
        $customer = $request->user();
        abort_unless($customer !== null, 404);
        $publicId = (string) $request->route('request');
        $quote = QuoteRequest::query()->where('customer_user_id', $customer->getKey())
            ->where('public_id', $publicId)->with(['items', 'transportService'])->firstOrFail();

        return (new QuoteRequestResource($quote))->response()->header('Cache-Control', 'no-store, private');
    }
}
