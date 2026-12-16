<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['booking_id', 'role', 'name', 'telephone', 'email', 'instructions', 'address_snapshot'])]
class BookingContact extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['address_snapshot' => 'array'];
    }

    /** @return BelongsTo<Booking,$this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
