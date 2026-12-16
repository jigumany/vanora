<?php

namespace App\Domains\Availability;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CheckAvailability
{
    /** @return array{available: bool, reasons: list<string>, intervals: list<array{starts_at: string, ends_at: string}>} */
    public function handle(int $organisationId, string $resourceType, int $resourceId, CarbonImmutable $start, CarbonImmutable $end, ?string $excludeReservationGroup = null): array
    {
        if (! in_array($resourceType, ['organisation', 'depot', 'vehicle', 'workforce'], true)
            || $start->greaterThanOrEqualTo($end) || $end->getTimestamp() - $start->getTimestamp() > 14 * 86400) {
            throw new InvalidArgumentException('Invalid resource or time interval.');
        }
        $resource = match ($resourceType) {
            'organisation' => DB::table('organisations')->where('id', $organisationId)->where('id', $resourceId)->first(['status']),
            'depot' => DB::table('depots')->where('organisation_id', $organisationId)->where('id', $resourceId)->first(['status']),
            'vehicle' => DB::table('vehicles')->where('organisation_id', $organisationId)->where('id', $resourceId)->first(['status']),
            'workforce' => DB::table('workforce_profiles')->where('organisation_id', $organisationId)->where('id', $resourceId)->first(['status']),
        };
        if ($resource === null || $resource->status !== 'active') {
            return $this->rejected('resource_inactive');
        }
        if (in_array($resourceType, ['vehicle', 'workforce'], true) && DB::table('resource_reservations')->where('organisation_id', $organisationId)
            ->where('resource_type', $resourceType)->where('resource_id', $resourceId)->whereIn('status', ['held', 'confirmed'])
            ->when($excludeReservationGroup !== null, fn ($query) => $query->where('reservation_group', '<>', $excludeReservationGroup))
            ->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())
            ->where(function ($query): void {
                $query->where('status', 'confirmed')->orWhereNull('hold_expires_at')->orWhere('hold_expires_at', '>', now('UTC'));
            })->exists()) {
            return $this->rejected('reserved');
        }
        if ($resourceType === 'workforce' && ! DB::table('workforce_profiles')->join('organisation_memberships', 'organisation_memberships.id', '=', 'workforce_profiles.membership_id')
            ->join('users', 'users.id', '=', 'organisation_memberships.user_id')->where('workforce_profiles.id', $resourceId)
            ->where('workforce_profiles.organisation_id', $organisationId)->where('organisation_memberships.status', 'active')->where('users.status', 'active')->exists()) {
            return $this->rejected('membership_inactive');
        }
        $startUtc = $start->utc();
        $endUtc = $end->utc();
        $exceptions = DB::table('availability_exceptions')->where('organisation_id', $organisationId)
            ->where('resource_type', $resourceType)->where('resource_id', $resourceId)
            ->where('starts_at', '<', $endUtc)->where('ends_at', '>', $startUtc)->get();
        foreach ($exceptions as $exception) {
            if ($exception->kind === 'unavailable') {
                return $this->rejected('unavailable_exception');
            }
        }
        $windows = [];
        foreach ($exceptions as $exception) {
            if ($exception->kind === 'available') {
                $windows[] = [CarbonImmutable::parse($exception->starts_at, 'UTC'), CarbonImmutable::parse($exception->ends_at, 'UTC')];
            }
        }
        $schedules = DB::table('working_intervals')->where('organisation_id', $organisationId)
            ->where('resource_type', $resourceType)->where('resource_id', $resourceId)->where('is_active', true)->get();
        foreach ($schedules as $schedule) {
            $timezone = $schedule->timezone;
            $firstDate = $startUtc->setTimezone($timezone)->startOfDay()->subDay();
            $lastDate = $endUtc->setTimezone($timezone)->startOfDay();
            for ($date = $firstDate; $date->lessThanOrEqualTo($lastDate); $date = $date->addDay()) {
                $day = $date->toDateString();
                if ($date->dayOfWeek !== (int) $schedule->weekday
                    || ($schedule->effective_from !== null && $day < $schedule->effective_from)
                    || ($schedule->effective_until !== null && $day > $schedule->effective_until)) {
                    continue;
                }
                $localStart = CarbonImmutable::parse($day.' '.$schedule->starts_at_local, $timezone);
                $endDate = $schedule->overnight ? $date->addDay()->toDateString() : $day;
                $localEnd = CarbonImmutable::parse($endDate.' '.$schedule->ends_at_local, $timezone);
                $windows[] = [$localStart->utc(), $localEnd->utc()];
            }
        }
        usort($windows, fn (array $a, array $b): int => $a[0]->getTimestamp() <=> $b[0]->getTimestamp());
        $cursor = $startUtc;
        $relevant = [];
        foreach ($windows as [$windowStart, $windowEnd]) {
            if ($windowEnd->lessThanOrEqualTo($cursor) || $windowStart->greaterThan($cursor)) {
                continue;
            }
            if ($windowEnd->greaterThan($cursor)) {
                $cursor = $windowEnd;
                $relevant[] = ['starts_at' => $windowStart->toIso8601String(), 'ends_at' => $windowEnd->toIso8601String()];
            }
            if ($cursor->greaterThanOrEqualTo($endUtc)) {
                return ['available' => true, 'reasons' => [], 'intervals' => $relevant];
            }
        }

        return ['available' => false, 'reasons' => ['outside_working_hours'], 'intervals' => $relevant];
    }

    /** @return array{available: bool, reasons: list<string>, intervals: list<array{starts_at: string, ends_at: string}>} */
    private function rejected(string $reason): array
    {
        return ['available' => false, 'reasons' => [$reason], 'intervals' => []];
    }
}
