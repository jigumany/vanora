<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BookingAllocation extends Model
{
    use HasUlids;

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['allocated_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime', 'released_at' => 'immutable_datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<WorkforceProfile, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(WorkforceProfile::class, 'driver_workforce_id');
    }

    /** @return BelongsToMany<WorkforceProfile, $this> */
    public function crew(): BelongsToMany
    {
        return $this->belongsToMany(WorkforceProfile::class, 'booking_allocation_crew', 'allocation_id', 'workforce_id')->withTimestamps();
    }
}
