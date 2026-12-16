<?php

namespace App\Domains\Reservations\Actions;

use App\Domains\Reservations\ReservationConflict;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class TransitionReservationGroup
{
    public function handle(int $organisationId, string $group, string $action, ?string $reason = null): int
    {
        if (! in_array($action, ['confirm', 'release', 'expire'], true)) {
            throw new \InvalidArgumentException('Invalid reservation transition.');
        }

        return DB::transaction(function () use ($organisationId, $group, $action, $reason): int {
            $rows = DB::table('resource_reservations')->where('organisation_id', $organisationId)->where('reservation_group', $group)->orderBy('id')->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                throw new \InvalidArgumentException('Reservation group is unavailable.');
            }$now = CarbonImmutable::now('UTC');
            foreach ($rows as $row) {
                $valid = match ($action) {
                    'confirm' => $row->status === 'held' && $row->hold_expires_at !== null && CarbonImmutable::parse($row->hold_expires_at, 'UTC')->greaterThan($now),'release' => in_array($row->status, ['held', 'confirmed'], true),'expire' => $row->status === 'held' && $row->hold_expires_at !== null && CarbonImmutable::parse($row->hold_expires_at, 'UTC')->lessThanOrEqualTo($now)
                };
                if (! $valid) {
                    throw new ReservationConflict('Reservation group cannot transition from its current state.');
                }
            }
            $status = match ($action) {
                'confirm' => 'confirmed','release' => 'released','expire' => 'expired'
            };
            $changes = ['status' => $status, 'updated_at' => $now];
            if ($action === 'confirm') {
                $changes['confirmed_at'] = $now;
                $changes['hold_expires_at'] = null;
            } else {
                $changes['released_at'] = $now;
                $changes['release_reason'] = $reason ?? $action;
            }

            return DB::table('resource_reservations')->whereIn('id', $rows->pluck('id'))->update($changes);
        }, 3);
    }
}
