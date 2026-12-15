<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property string $public_id @property string $code @property string $name @property string|null $description @property bool $is_active @property int $display_order @property-read \Illuminate\Database\Eloquent\Collection<int, InventoryItem> $items */
class InventoryCategory extends Model
{
    use HasUlids;

    protected $guarded = [];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return HasMany<InventoryItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryItem::class, 'category_id');
    }
}
