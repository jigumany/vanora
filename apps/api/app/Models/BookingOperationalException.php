<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingOperationalException extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reported_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }
}
