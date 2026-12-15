<?php

namespace App\Domains\Geography;

use Illuminate\Support\Facades\DB;

final class CoverageCheck
{
    /** @param array{longitude: float, latitude: float, postcode: string} $collection
     * @param  array{longitude: float, latitude: float, postcode: string}  $delivery
     * @return array{eligible: bool, collection_covered: bool, delivery_covered: bool, reasons: list<string>}
     */
    public function forOrganisation(int $organisationId, array $collection, array $delivery): array
    {
        $collectionCovered = $this->covers($organisationId, 'collection', $collection);
        $deliveryCovered = $this->covers($organisationId, 'delivery', $delivery);
        $reasons = [];
        if (! $collectionCovered) {
            $reasons[] = 'collection_outside_coverage';
        }
        if (! $deliveryCovered) {
            $reasons[] = 'delivery_outside_coverage';
        }

        return ['eligible' => $collectionCovered && $deliveryCovered, 'collection_covered' => $collectionCovered,
            'delivery_covered' => $deliveryCovered, 'reasons' => $reasons];
    }

    /** @param array{longitude: float, latitude: float, postcode: string} $location */
    private function covers(int $organisationId, string $purpose, array $location): bool
    {
        $postcode = strtoupper(preg_replace('/\s+/', '', $location['postcode']));
        $outward = substr($postcode, 0, -3);
        $point = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)';

        return DB::table('service_areas as area')->leftJoin('depots as depot', function ($join): void {
            $join->on('depot.id', '=', 'area.depot_id')->on('depot.organisation_id', '=', 'area.organisation_id');
        })->where('area.organisation_id', $organisationId)->where('area.is_active', true)
            ->whereIn('area.purpose', [$purpose, 'both'])
            ->whereRaw("((area.coverage_type = 'postcode' AND area.postcode_pattern IN (?, ?)) OR (area.coverage_type = 'radius' AND depot.status = 'active' AND depot.location IS NOT NULL AND ST_DWithin(depot.location::geography, {$point}::geography, area.radius_metres)) OR (area.coverage_type = 'polygon' AND ST_Covers(area.polygon, {$point})))", [$postcode, $outward, $location['longitude'], $location['latitude'], $location['longitude'], $location['latitude']])->exists();
    }
}
