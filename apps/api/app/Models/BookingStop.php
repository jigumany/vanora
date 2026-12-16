<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['booking_id', 'position', 'type', 'location_snapshot', 'instructions', 'requested_at'])]
class BookingStop extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['location_snapshot' => 'array', 'requested_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Booking,$this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
