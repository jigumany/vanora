<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $public_id
 * @property int $category_id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property int $crew_required
 * @property bool $is_active
 * @property int|null $length_mm
 * @property int|null $width_mm
 * @property int|null $height_mm
 * @property int|null $weight_grams
 * @property bool $fragile
 * @property bool $stackable
 * @property bool $disassembly_possible
 * @property bool $restricted_goods
 * @property bool $prohibited_goods
 * @property array<int, string> $permitted_orientations
 * @property array<int, string> $handling_requirements
 * @property array<int, string> $required_equipment
 * @property-read InventoryCategory|null $category
 * @property-read Collection<int, InventoryVariant> $variants
 */
class InventoryItem extends Model
{
    use HasUlids;

    protected $guarded = [];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'fragile' => 'boolean', 'stackable' => 'boolean', 'disassembly_possible' => 'boolean', 'restricted_goods' => 'boolean', 'prohibited_goods' => 'boolean', 'permitted_orientations' => 'array', 'handling_requirements' => 'array', 'required_equipment' => 'array'];
    }

    /** @return BelongsTo<InventoryCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'category_id');
    }

    /** @return HasMany<InventoryVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(InventoryVariant::class);
    }
}
