<?php

namespace App\Models;

use App\Enums\DepotStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $public_id
 * @property int $organisation_id
 * @property DepotStatus $status
 * @property bool $is_primary
 * @property float|null $longitude
 * @property float|null $latitude
 */
#[Fillable(['name', 'reference', 'address_line_1', 'address_line_2', 'city', 'county', 'postcode', 'country_code', 'timezone', 'contact_email', 'contact_phone', 'status'])]
class Depot extends Model
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => DepotStatus::class, 'is_primary' => 'boolean', 'longitude' => 'float', 'latitude' => 'float'];
    }
}
