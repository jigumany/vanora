<?php

namespace App\Domains\Pricing;

use App\Models\RateCardVersion;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class ResolveRateCardVersion
{
    public function handle(int $organisationId, int $organisationServiceId, ?int $vehicleTypeId, Carbon $at): RateCardVersion
    {
        $versions = RateCardVersion::query()->join('rate_cards', 'rate_cards.id', '=', 'rate_card_versions.rate_card_id')
            ->where('rate_cards.organisation_id', $organisationId)->where('rate_cards.is_active', true)->where('rate_card_versions.status', 'published')
            ->where('rate_card_versions.effective_from', '<=', $at)->where(fn ($query) => $query->whereNull('rate_card_versions.effective_until')->orWhere('rate_card_versions.effective_until', '>', $at))
            ->where(fn ($query) => $query->whereNull('rate_cards.organisation_service_id')->orWhere('rate_cards.organisation_service_id', $organisationServiceId))
            ->where(fn ($query) => $vehicleTypeId === null ? $query->whereNull('rate_cards.vehicle_type_id') : $query->whereNull('rate_cards.vehicle_type_id')->orWhere('rate_cards.vehicle_type_id', $vehicleTypeId))
            ->select('rate_card_versions.*')->with('rateCard')->get()->map(fn (RateCardVersion $version) => [
                'model' => $version,
                // Combined applicability wins, then service-specific, then vehicle-specific, then generic.
                'specificity' => ((int) ($version->rateCard->organisation_service_id !== null) * 2)
                    + (int) ($version->rateCard->vehicle_type_id !== null),
            ]);
        if ($versions->isEmpty()) {
            throw ValidationException::withMessages(['rate_card' => 'No published rate card applies for the requested service, vehicle and date.']);
        }
        $score = $versions->max('specificity');
        $selected = $versions->where('specificity', $score);
        if ($selected->count() !== 1) {
            throw ValidationException::withMessages(['rate_card' => 'More than one published rate card matches this request. Resolve the overlapping applicability before calculating.']);
        }

        return $selected->first()['model'];
    }
}
