<?php

namespace App\Domains\Geography;

use Illuminate\Support\Facades\DB;

final class CoverageCheck
{
    public function hasGeographicCoverage(int $organisationId, string $purpose): bool
    {
        return DB::table('service_areas')->where('organisation_id', $organisationId)->where('is_active', true)
            ->whereIn('purpose', [$purpose, 'both'])->whereIn('coverage_type', ['radius', 'polygon'])->exists();
    }

    /** @param array{longitude?: float, latitude?: float, postcode?: string} $collection
     * @param  array{longitude?: float, latitude?: float, postcode?: string}  $delivery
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

    /** @param array{longitude?: float, latitude?: float, postcode?: string} $location */
    private function covers(int $organisationId, string $purpose, array $location): bool
    {
        $postcode = strtoupper(preg_replace('/\s+/', '', (string) ($location['postcode'] ?? '')));
        $outward = strlen($postcode) > 3 ? substr($postcode, 0, -3) : $postcode;
        $hasCoordinates = isset($location['longitude'], $location['latitude']);
        $point = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)';

        $query = DB::table('service_areas as area')->leftJoin('depots as depot', function ($join): void {
            $join->on('depot.id', '=', 'area.depot_id')->on('depot.organisation_id', '=', 'area.organisation_id');
        })->where('area.organisation_id', $organisationId)->where('area.is_active', true)
            ->whereIn('area.purpose', [$purpose, 'both']);

        if ($hasCoordinates) {
            return $query->where(function ($coverage) use ($postcode, $outward, $point, $location): void {
                $coverage->where(fn ($postcodeQuery) => $postcodeQuery->where('area.coverage_type', 'postcode')->whereIn('area.postcode_pattern', array_values(array_filter([$postcode, $outward]))))
                    ->orWhere(fn ($geo) => $geo->where('area.coverage_type', 'radius')->where('depot.status', 'active')->whereNotNull('depot.location')->whereRaw("ST_DWithin(depot.location::geography, {$point}::geography, area.radius_metres)", [$location['longitude'], $location['latitude']]))
                    ->orWhere(fn ($geo) => $geo->where('area.coverage_type', 'polygon')->whereRaw("ST_Covers(area.polygon, {$point})", [$location['longitude'], $location['latitude']]));
            })->exists();
        }

        return $postcode !== '' && $query->where('area.coverage_type', 'postcode')->whereIn('area.postcode_pattern', array_values(array_filter([$postcode, $outward])))->exists();
    }
}
