<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property string $public_id
 * @property int $organisation_id
 * @property string $status
 * @property string $registration_number
 * @property string $vehicle_type_public_id
 * @property string|null $depot_public_id
 * @property string|null $manufacturer
 * @property string|null $model
 * @property int|null $model_year
 * @property string|null $reference
 * @property int|null $internal_length_mm
 * @property int|null $internal_width_mm
 * @property int|null $internal_height_mm
 * @property int|null $door_width_mm
 * @property int|null $door_height_mm
 * @property int|null $usable_payload_grams
 * @property int|null $gross_vehicle_weight_grams
 * @property bool $capacity_verified
 * @property string|null $notes
 * @property-read Collection<int, EquipmentType> $equipmentTypes
 */
class Vehicle extends Model
{
    use HasUlids;

    protected $guarded = ['id', 'public_id', 'organisation_id'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return ['capacity_verified' => 'boolean'];
    }

    /** @return BelongsToMany<EquipmentType, $this> */
    public function equipmentTypes(): BelongsToMany
    {
        return $this->belongsToMany(EquipmentType::class, 'vehicle_equipment')->withPivot(['quantity', 'notes']);
    }
}
