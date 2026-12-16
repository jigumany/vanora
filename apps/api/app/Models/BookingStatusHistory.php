<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['booking_id', 'dimension', 'from_status', 'to_status', 'actor_user_id', 'reason', 'metadata', 'created_at'])]
class BookingStatusHistory extends Model
{
    protected $table = 'booking_status_history';

    public $timestamps = false;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Booking,$this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
