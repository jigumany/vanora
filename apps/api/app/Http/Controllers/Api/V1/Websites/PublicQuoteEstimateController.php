<?php

namespace App\Http\Controllers\Api\V1\Websites;

use App\Domains\Quotations\Actions\CalculatePublicQuoteEstimate;
use App\Domains\Websites\ResolvePublicWebsiteHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PublicQuoteEstimateController
{
    public function __invoke(Request $request, string $hostname, ResolvePublicWebsiteHost $hosts, CalculatePublicQuoteEstimate $estimate): JsonResponse
    {
        $data = $request->validate([
            'transport_service_id' => ['required', 'string', 'size:26'],
            'collection_postcode' => ['required', 'string', 'max:10', 'regex:/^(?:GIR\s?0AA|(?:[A-PR-UWYZ][0-9][0-9A-HJKSTUW]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9ABEHMNPRVWXY]?)\s?[0-9][ABD-HJLNP-UW-Z]{2})$/i'],
            'delivery_postcode' => ['required', 'string', 'max:10', 'regex:/^(?:GIR\s?0AA|(?:[A-PR-UWYZ][0-9][0-9A-HJKSTUW]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9ABEHMNPRVWXY]?)\s?[0-9][ABD-HJLNP-UW-Z]{2})$/i'],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:item_id,variant_id,quantity'],
            'items.*.item_id' => ['required', 'string', 'size:26'],
            'items.*.variant_id' => ['nullable', 'string', 'size:26'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);
        $domain = $hosts->handle($hostname);
        $result = $estimate->handle((int) $domain->organisation_id, $data['transport_service_id'], $data['collection_postcode'],
            $data['delivery_postcode'], $data['items'], $data['preferred_date'] ?? null);

        return response()->json(['data' => $result])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
