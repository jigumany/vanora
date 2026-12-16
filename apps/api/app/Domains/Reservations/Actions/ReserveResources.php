<?php

namespace App\Domains\Reservations\Actions;

use App\Domains\Availability\CheckAvailability;
use App\Domains\Reservations\ReservationConflict;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ReserveResources
{
    /** @param list<array{type: 'vehicle'|'workforce', id: int, role?: 'driver'|'assistant'|null}> $resources @return list<int> */
    public function handle(int $organisationId, int $bookingId, array $resources, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?int $createdBy, bool $hold = true): array
    {
        if ($resources === [] || $startsAt->greaterThanOrEqualTo($endsAt) || $endsAt->getTimestamp() - $startsAt->getTimestamp() > 14 * 86400) {
            throw new \InvalidArgumentException('A non-empty resource set and valid operational interval are required.');
        }
        foreach ($resources as $resource) {
            if ($resource['id'] < 1 || ($resource['type'] === 'vehicle' && isset($resource['role'])) || ($resource['type'] === 'workforce' && ! in_array($resource['role'] ?? null, ['driver', 'assistant'], true))) {
                throw new \InvalidArgumentException('Invalid reservation resource.');
            }
        }
        $resources = array_values(array_unique($resources, SORT_REGULAR));
        usort($resources, fn (array $a, array $b): int => [$a['type'], $a['id']] <=> [$b['type'], $b['id']]);
        try {
            return DB::transaction(function () use ($organisationId, $bookingId, $resources, $startsAt, $endsAt, $createdBy, $hold): array {
                if (! DB::table('bookings')->where('id', $bookingId)->where('provider_organisation_id', $organisationId)->lockForUpdate()->exists()) {
                    throw new \InvalidArgumentException('Booking is unavailable in this organisation.');
                }
                $physicalWorkforceIds = collect($resources)->where('type', 'workforce')->pluck('id')->all();
                $userIds = $physicalWorkforceIds === [] ? [] : DB::table('workforce_profiles as workforce')
                    ->join('organisation_memberships as membership', function ($join): void {
                        $join->on('membership.id', '=', 'workforce.membership_id')
                            ->on('membership.organisation_id', '=', 'workforce.organisation_id');
                    })
                    ->where('workforce.organisation_id', $organisationId)
                    ->whereIn('workforce.id', $physicalWorkforceIds)
                    ->pluck('membership.user_id')
                    ->all();
                $expiredGroups = DB::table('resource_reservations')->where('status', 'held')->where('hold_expires_at', '<=', now('UTC'))->where(function ($query) use ($organisationId, $resources, $userIds): void {
                    $query->where(function ($tenantQuery) use ($organisationId, $resources): void {
                        foreach ($resources as $resource) {
                            $tenantQuery->orWhere(function ($match) use ($organisationId, $resource): void {
                                $match->where('organisation_id', $organisationId)->where('resource_type', $resource['type'])->where('resource_id', $resource['id']);
                            });
                        }
                    });
                    if ($userIds !== []) {
                        $query->orWhereIn('physical_user_id', $userIds);
                    }
                })->get(['organisation_id', 'reservation_group'])->unique(fn ($row): string => $row->organisation_id.':'.$row->reservation_group);
                foreach ($expiredGroups as $expired) {
                    app(TransitionReservationGroup::class)->handle((int) $expired->organisation_id, (string) $expired->reservation_group, 'expire');
                }
                $group = (string) Str::ulid();
                $ids = [];
                $now = CarbonImmutable::now('UTC');
                foreach ($resources as $resource) {
                    if (! app(CheckAvailability::class)->handle($organisationId, $resource['type'], $resource['id'], $startsAt, $endsAt)['available']) {
                        throw new ReservationConflict('Resource is not operationally available.');
                    }
                    $ids[] = DB::table('resource_reservations')->insertGetId(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisationId, 'booking_id' => $bookingId, 'resource_type' => $resource['type'], 'resource_role' => $resource['role'] ?? null, 'resource_id' => $resource['id'], 'reservation_group' => $group, 'starts_at' => $startsAt->utc(), 'ends_at' => $endsAt->utc(), 'status' => $hold ? 'held' : 'confirmed', 'hold_expires_at' => $hold ? $now->addMinutes((int) config('reservations.hold_minutes', 15)) : null, 'created_by' => $createdBy, 'confirmed_at' => $hold ? null : $now, 'created_at' => $now, 'updated_at' => $now]);
                }

                return $ids;
            }, 3);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'resource_reservations_') || str_contains($e->getMessage(), '23P01')) {
                throw new ReservationConflict('One or more resources are already reserved for that interval.', previous: $e);
            }throw $e;
        }
    }
}
