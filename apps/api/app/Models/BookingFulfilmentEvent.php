<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingFulfilmentEvent extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'recorded_at' => 'immutable_datetime', 'details' => 'array'];
    }
}
