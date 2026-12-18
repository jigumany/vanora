<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property string $public_id
 * @property int $organisation_id
 * @property int $transport_service_id
 * @property bool $is_enabled
 * @property bool $website_visible
 * @property-read TransportService $transportService
 */
#[Fillable(['is_enabled', 'website_visible', 'public_description', 'website_title', 'website_display_order', 'minimum_notice_minutes', 'maximum_advance_days', 'minimum_crew_size', 'additional_labour_available', 'manual_review_required', 'same_day_accepted'])]
class OrganisationService extends Model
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
        return ['is_enabled' => 'boolean', 'website_visible' => 'boolean', 'website_display_order' => 'integer', 'minimum_notice_minutes' => 'integer', 'maximum_advance_days' => 'integer',
            'minimum_crew_size' => 'integer', 'additional_labour_available' => 'boolean', 'manual_review_required' => 'boolean', 'same_day_accepted' => 'boolean'];
    }

    /** @return BelongsTo<TransportService, $this> */
    public function transportService(): BelongsTo
    {
        return $this->belongsTo(TransportService::class);
    }

    /** @return BelongsToMany<VehicleType, $this> */
    public function vehicleTypes(): BelongsToMany
    {
        return $this->belongsToMany(VehicleType::class, 'organisation_service_vehicle_types')
            ->withPivot(['website_title', 'website_capacity_label', 'website_description', 'website_equipment', 'website_display_order']);
    }
}
