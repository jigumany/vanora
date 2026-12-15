<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $quotation_revision_id @property string $code @property string $description @property int $total_minor */
#[Fillable(['quotation_revision_id', 'position', 'code', 'description', 'quantity', 'unit', 'unit_rate_minor', 'net_minor', 'discount_minor', 'tax_minor', 'total_minor', 'metadata'])]
class QuotationLineItem extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    /** @return BelongsTo<QuotationRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(QuotationRevision::class, 'quotation_revision_id');
    }
}
