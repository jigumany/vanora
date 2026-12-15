<?php

namespace App\Models;

use Database\Factories\TransportServiceFactory;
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
 */
#[Fillable(['code', 'name', 'description', 'is_active', 'display_order'])]
class TransportService extends Model
{
    /** @use HasFactory<TransportServiceFactory> */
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
        return ['is_active' => 'boolean', 'display_order' => 'integer'];
    }
}
