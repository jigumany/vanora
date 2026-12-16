<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $public_id
 * @property string|null $membership_public_id
 * @property string|null $depot_public_id
 * @property string|null $reference
 * @property bool $can_drive
 * @property bool $can_load
 * @property string $status
 * @property string $driving_status
 * @property array<int, string>|null $licence_categories
 * @property Carbon|null $licence_expires_on
 * @property string|null $default_vehicle_public_id
 * @property string|null $notes
 */
class WorkforceProfile extends Model
{
    use HasUlids;

    protected $guarded = ['id', 'public_id', 'organisation_id'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return BelongsTo<OrganisationMembership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(OrganisationMembership::class, 'membership_id');
    }

    protected function casts(): array
    {
        return ['can_drive' => 'boolean', 'can_load' => 'boolean', 'licence_expires_on' => 'date'];
    }
}
