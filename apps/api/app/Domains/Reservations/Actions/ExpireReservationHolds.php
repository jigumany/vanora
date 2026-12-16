<?php

namespace App\Domains\Reservations\Actions;

use App\Domains\Reservations\ReservationConflict;
use Illuminate\Support\Facades\DB;

final class ExpireReservationHolds
{
    public function handle(int $limit = 200): int
    {
        if ($limit < 1 || $limit > 1000) {
            throw new \InvalidArgumentException('Expiry batch must be between 1 and 1000.');
        }$groups = DB::table('resource_reservations')->where('status', 'held')->where('hold_expires_at', '<=', now('UTC'))->orderBy('hold_expires_at')->limit($limit)->get(['organisation_id', 'reservation_group']);
        $count = 0;
        foreach ($groups as $row) {
            try {
                $count += app(TransitionReservationGroup::class)->handle((int) $row->organisation_id, (string) $row->reservation_group, 'expire');
            } catch (ReservationConflict) {
            }
        }

        return $count;
    }
}
