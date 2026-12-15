<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $public_id
 * @property int $organisation_id
 * @property string $name
 * @property string $coverage_type
 * @property string $purpose
 * @property bool $is_active
 * @property int|null $radius_metres
 * @property string|null $postcode_pattern
 * @property string|null $depot_public_id
 * @property array<string, mixed>|null $polygon_geojson
 */
class ServiceArea extends Model
{
    use HasUlids;

    protected $guarded = ['id', 'public_id', 'organisation_id'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'radius_metres' => 'integer'];
    }
}
