<?php

namespace App\Http\Controllers\Api\V1\Websites;

use App\Domains\Websites\ResolvePublicWebsiteHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PublicWebsiteCoverageController
{
    public function check(Request $request, string $hostname, ResolvePublicWebsiteHost $hosts): JsonResponse
    {
        $domain = $hosts->handle($hostname);
        $data = $request->validate([
            'collection_postcode' => ['required', 'string', 'max:10', 'regex:/^(?:GIR\s?0AA|(?:[A-PR-UWYZ][0-9][0-9A-HJKSTUW]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9ABEHMNPRVWXY]?)\s?[0-9][ABD-HJLNP-UW-Z]{2})$/i'],
            'delivery_postcode' => ['required', 'string', 'max:10', 'regex:/^(?:GIR\s?0AA|(?:[A-PR-UWYZ][0-9][0-9A-HJKSTUW]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9ABEHMNPRVWXY]?)\s?[0-9][ABD-HJLNP-UW-Z]{2})$/i'],
        ]);
        $organisationId = (int) $domain->organisation_id;
        $collection = $this->postcodeStatus($organisationId, 'collection', $data['collection_postcode']);
        $delivery = $this->postcodeStatus($organisationId, 'delivery', $data['delivery_postcode']);
        $statuses = [$collection, $delivery];
        $allCovered = $collection === 'covered' && $delivery === 'covered';
        $outside = in_array('outside_configured_coverage', $statuses, true);
        $response = [
            'collection_status' => $collection,
            'delivery_status' => $delivery,
            'coverage_status' => $allCovered ? 'covered' : ($outside ? 'outside_configured_coverage' : 'operator_confirmation_required'),
            'operator_confirmation_required' => ! $allCovered,
            'reservation_created' => false,
        ];

        return response()->json(['data' => $response])->header('Cache-Control', 'private, no-store');
    }

    private function postcodeStatus(int $organisationId, string $purpose, string $postcode): string
    {
        $normalized = strtoupper((string) preg_replace('/\s+/', '', $postcode));
        $outward = substr($normalized, 0, -3);
        $areas = DB::table('service_areas')->where('organisation_id', $organisationId)->where('is_active', true)
            ->whereIn('purpose', [$purpose, 'both']);
        if ((clone $areas)->where('coverage_type', 'postcode')->whereIn('postcode_pattern', [$normalized, $outward])->exists()) {
            return 'covered';
        }
        if ((clone $areas)->whereIn('coverage_type', ['radius', 'polygon'])->exists()) {
            return 'operator_confirmation_required';
        }

        return 'outside_configured_coverage';
    }
}
