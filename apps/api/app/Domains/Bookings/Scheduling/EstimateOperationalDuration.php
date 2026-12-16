<?php

namespace App\Domains\Bookings\Scheduling;

use Carbon\CarbonImmutable;

final class EstimateOperationalDuration
{
    /** @param array{approach_seconds:?int,loading_seconds:?int,loaded_journey_seconds:?int,unloading_seconds:?int,return_journey_seconds:?int,access_seconds:int,buffer_seconds:int} $inputs
     * @return array{estimated:bool,estimated_operational_start:string,estimated_collection_at:?string,estimated_delivery_at:?string,estimated_operational_end:?string,reservation_duration_seconds:?int,manual_review_reasons:list<string>,assumptions:list<string>}
     */
    public function handle(CarbonImmutable $operationalStart, array $inputs): array
    {
        $reasons = [];
        foreach (['approach_seconds', 'loading_seconds', 'loaded_journey_seconds', 'unloading_seconds'] as $field) {
            if ($inputs[$field] === null || $inputs[$field] < 0) {
                $reasons[] = strtoupper($field).'_REQUIRED';
            }
        }
        if ($reasons !== []) {
            return ['estimated' => false, 'estimated_operational_start' => $operationalStart->utc()->toISOString(), 'estimated_collection_at' => null, 'estimated_delivery_at' => null, 'estimated_operational_end' => null, 'reservation_duration_seconds' => null, 'manual_review_reasons' => $reasons, 'assumptions' => []];
        }
        $approach = (int) $inputs['approach_seconds'];
        $loading = (int) $inputs['loading_seconds'];
        $journey = (int) $inputs['loaded_journey_seconds'];
        $unloading = (int) $inputs['unloading_seconds'];
        $return = max(0, (int) ($inputs['return_journey_seconds'] ?? 0));
        $access = max(0, $inputs['access_seconds']);
        $buffer = max(0, $inputs['buffer_seconds']);
        $collection = $operationalStart->utc()->addSeconds($approach + $access);
        $delivery = $collection->addSeconds($loading + $journey);
        $end = $delivery->addSeconds($unloading + $return + $buffer);

        return ['estimated' => true, 'estimated_operational_start' => $operationalStart->utc()->toISOString(), 'estimated_collection_at' => $collection->toISOString(), 'estimated_delivery_at' => $delivery->toISOString(), 'estimated_operational_end' => $end->toISOString(), 'reservation_duration_seconds' => $end->getTimestamp() - $operationalStart->utc()->getTimestamp(), 'manual_review_reasons' => [], 'assumptions' => ['Loaded journey time uses the accepted quotation route snapshot when available.', 'Loading, unloading, access and approach durations are operator estimates.', 'Reservation includes return journey and configured operational buffer.']];
    }
}
