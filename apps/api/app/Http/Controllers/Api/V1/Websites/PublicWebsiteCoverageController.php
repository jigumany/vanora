<?php

namespace App\Http\Controllers\Api\V1\Websites;

use App\Domains\Geography\CoverageCheck;
use App\Domains\Geography\PostcodeGeocoder;
use App\Domains\Geography\PostcodeLookupUnavailable;
use App\Domains\Websites\ResolvePublicWebsiteHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PublicWebsiteCoverageController
{
    public function check(Request $request, string $hostname, ResolvePublicWebsiteHost $hosts, CoverageCheck $coverage, PostcodeGeocoder $geocoder): JsonResponse
    {
        $domain = $hosts->handle($hostname);
        $data = $request->validate([
            'collection_postcode' => ['required', 'string', 'max:10', 'regex:/^(?:GIR\s?0AA|(?:[A-PR-UWYZ][0-9][0-9A-HJKSTUW]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9ABEHMNPRVWXY]?)\s?[0-9][ABD-HJLNP-UW-Z]{2})$/i'],
            'delivery_postcode' => ['required', 'string', 'max:10', 'regex:/^(?:GIR\s?0AA|(?:[A-PR-UWYZ][0-9][0-9A-HJKSTUW]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9ABEHMNPRVWXY]?)\s?[0-9][ABD-HJLNP-UW-Z]{2})$/i'],
        ]);
        $organisationId = (int) $domain->organisation_id;
        $collectionPostcode = $this->normalizePostcode($data['collection_postcode']);
        $deliveryPostcode = $this->normalizePostcode($data['delivery_postcode']);
        $collection = ['postcode' => $collectionPostcode];
        $delivery = ['postcode' => $deliveryPostcode];
        $result = $coverage->forOrganisation($organisationId, $collection, $delivery);

        // Explicit postcode areas need no external lookup. Radius and polygon checks
        // do, and must use the same geodesic rules as estimate eligibility.
        $lookupUnavailable = false;
        $needsGeocoding = (! $result['collection_covered'] && $coverage->hasGeographicCoverage($organisationId, 'collection'))
            || (! $result['delivery_covered'] && $coverage->hasGeographicCoverage($organisationId, 'delivery'));
        if ($needsGeocoding) {
            try {
                $collection = ['postcode' => $collectionPostcode, ...$geocoder->locate($collectionPostcode)];
                $delivery = ['postcode' => $deliveryPostcode, ...$geocoder->locate($deliveryPostcode)];
                $result = $coverage->forOrganisation($organisationId, $collection, $delivery);
            } catch (PostcodeLookupUnavailable) {
                $lookupUnavailable = true;
            }
        }
        $collectionStatus = $lookupUnavailable ? 'provider_unavailable' : ($result['collection_covered'] ? 'covered' : 'outside_configured_coverage');
        $deliveryStatus = $lookupUnavailable ? 'provider_unavailable' : ($result['delivery_covered'] ? 'covered' : 'outside_configured_coverage');
        $allCovered = ! $lookupUnavailable && $result['eligible'];
        $outside = ! $lookupUnavailable && (! $result['collection_covered'] || ! $result['delivery_covered']);
        $response = [
            'collection_status' => $collectionStatus,
            'delivery_status' => $deliveryStatus,
            'coverage_status' => $allCovered ? 'covered' : ($lookupUnavailable ? 'provider_unavailable' : 'outside_configured_coverage'),
            'operator_confirmation_required' => ! $allCovered,
            'reservation_created' => false,
        ];

        return response()->json(['data' => $response])->header('Cache-Control', 'private, no-store');
    }

    private function normalizePostcode(string $postcode): string
    {
        return strtoupper(trim((string) preg_replace('/\s+/', ' ', $postcode)));
    }
}
