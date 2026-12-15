<?php

namespace App\Models;

use Database\Factories\VehicleTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $public_id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 * @property int $display_order
 * @property int|null $internal_length_mm
 * @property int|null $internal_width_mm
 * @property int|null $internal_height_mm
 * @property int|null $door_width_mm
 * @property int|null $door_height_mm
 * @property int|null $indicative_payload_grams
 */
#[Fillable(['code', 'name', 'description', 'is_active', 'display_order', 'internal_length_mm', 'internal_width_mm', 'internal_height_mm', 'door_width_mm', 'door_height_mm', 'indicative_payload_grams'])]
class VehicleType extends Model
{
    /** @use HasFactory<VehicleTypeFactory> */
    use HasFactory;

    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'defaults_are_estimates' => 'boolean', 'display_order' => 'integer',
            'internal_length_mm' => 'integer', 'internal_width_mm' => 'integer', 'internal_height_mm' => 'integer',
            'door_width_mm' => 'integer', 'door_height_mm' => 'integer', 'indicative_payload_grams' => 'integer'];
    }
}
