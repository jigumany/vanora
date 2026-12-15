<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $public_id
 * @property int $organisation_id
 * @property string $name
 * @property bool $is_active
 * @property int|null $organisation_service_id
 * @property int|null $vehicle_type_id
 * @property-read Collection<int, RateCardVersion> $versions
 * @property-read OrganisationService|null $organisationService
 * @property-read VehicleType|null $vehicleType
 */
class RateCard extends Model
{
    use HasUlids;

    protected $guarded = ['id', 'public_id', 'organisation_id', 'created_by', 'created_at', 'updated_at'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Organisation,$this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return HasMany<RateCardVersion,$this> */
    public function versions(): HasMany
    {
        return $this->hasMany(RateCardVersion::class);
    }

    /** @return BelongsTo<OrganisationService,$this> */
    public function organisationService(): BelongsTo
    {
        return $this->belongsTo(OrganisationService::class);
    }

    /** @return BelongsTo<VehicleType,$this> */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }
}
