<?php

namespace Database\Seeders;

use App\Models\Organisation;
use App\Models\OrganisationService;
use App\Models\Quotation;
use App\Models\QuotationAcceptance;
use App\Models\QuotationLineItem;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\RateCard;
use App\Models\RateCardVersion;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PrestonQuotationSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || ! (bool) env('VANORA_SEED_OPERATIONAL_DEMO', false)) {
            throw new RuntimeException('Preston quotation demo data requires local/testing and VANORA_SEED_OPERATIONAL_DEMO=true.');
        }
        $ownerEmail = mb_strtolower(trim((string) env('VANORA_DEMO_OWNER_EMAIL', '')));
        $owner = User::query()->where('email', $ownerEmail)->whereNotNull('email_verified_at')->first();
        $provider = Organisation::query()->where('slug', 'vanora-preston-demo')->first();
        $ownerMembership = $owner && $provider
            ? DB::table('organisation_memberships as m')->join('access_roles as r', 'r.id', '=', 'm.role_id')
                ->where('m.organisation_id', $provider->getKey())->where('m.user_id', $owner->getKey())
                ->where('m.status', 'active')->where('r.key', 'organisation.owner')->exists()
            : false;
        if (! $owner || ! $provider || ((int) $provider->created_by !== (int) $owner->getKey() && ! $ownerMembership)) {
            throw new RuntimeException('Run the Preston operations seeder for a verified active owner of the demo organisation before seeding quotation examples.');
        }
        $service = OrganisationService::query()->where('organisation_id', $provider->getKey())->where('is_enabled', true)->with('transportService')->orderBy('id')->first();
        if (! $service) {
            throw new RuntimeException('The Preston demo provider needs at least one enabled transport service before quotation examples can be seeded.');
        }

        $rateVersions = [];
        foreach (['medium-van' => 12900, 'large-van' => 16900] as $typeCode => $price) {
            $type = VehicleType::query()->where('code', $typeCode)->where('is_active', true)->first();
            if (! $type) {
                continue;
            }
            $cardName = 'Phase 04 demo '.str_replace('-', ' ', $typeCode);
            $card = RateCard::query()->where('organisation_id', $provider->getKey())->where('name', $cardName)->first();
            if (! $card) {
                $card = new RateCard;
                $card->forceFill(['organisation_id' => $provider->getKey(), 'organisation_service_id' => $service->getKey(),
                    'vehicle_type_id' => $type->getKey(), 'name' => $cardName, 'is_active' => true, 'created_by' => $owner->getKey()])->save();
            }
            $version = $card->versions()->where('status', 'published')->orderByDesc('version')->first();
            if (! $version) {
                $version = new RateCardVersion;
                $version->forceFill(['rate_card_id' => $card->getKey(), 'version' => (int) $card->versions()->max('version') + 1,
                    'status' => 'published', 'strategy' => $typeCode === 'medium-van' ? 'distance' : 'hourly', 'currency' => 'GBP', 'tax_mode' => 'none', 'tax_rate_basis_points' => 0,
                    'components' => $typeCode === 'medium-van'
                        ? ['base_charge_minor' => 3500, 'distance_rate_minor_per_km' => 850, 'included_distance_metres' => 5000]
                        : ['base_charge_minor' => 2500, 'hourly_rate_minor' => 4200, 'minimum_duration_minutes' => 120], 'minimum_charge_minor' => $price,
                    'effective_from' => now()->subYear(), 'effective_until' => null, 'created_by' => $owner->getKey(), 'published_at' => now()])->save();
            }
            $rateVersions[$typeCode] = $version;
        }
        if ($rateVersions === []) {
            throw new RuntimeException('No suitable active Preston demo vehicle types are available for rate cards.');
        }

        $isolationProvider = Organisation::query()->where('slug', 'vanora-isolation-demo')->firstOrFail();
        $isolationCreatorId = (int) $isolationProvider->created_by;
        $isolationService = OrganisationService::query()->where('organisation_id', $isolationProvider->getKey())
            ->where('transport_service_id', $service->transport_service_id)->first();
        if (! $isolationService) {
            $isolationService = new OrganisationService;
            $isolationService->forceFill(['organisation_id' => $isolationProvider->getKey(), 'transport_service_id' => $service->transport_service_id,
                'is_enabled' => true, 'minimum_crew_size' => 1])->save();
        }
        $isolationCard = RateCard::query()->where('organisation_id', $isolationProvider->getKey())->where('name', 'Phase 04 isolation distance')->first();
        if (! $isolationCard) {
            $isolationCard = new RateCard;
            $isolationCard->forceFill(['organisation_id' => $isolationProvider->getKey(), 'organisation_service_id' => $isolationService->getKey(),
                'name' => 'Phase 04 isolation distance', 'is_active' => true, 'created_by' => $isolationCreatorId])->save();
            $isolationVersion = new RateCardVersion;
            $isolationVersion->forceFill(['rate_card_id' => $isolationCard->getKey(), 'version' => 1, 'status' => 'published', 'strategy' => 'distance',
                'currency' => 'GBP', 'tax_mode' => 'none', 'tax_rate_basis_points' => 0,
                'components' => ['base_charge_minor' => 5200, 'distance_rate_minor_per_km' => 1100, 'included_distance_metres' => 3000],
                'minimum_charge_minor' => 5200, 'effective_from' => now()->subYear(), 'effective_until' => null,
                'created_by' => $isolationCreatorId, 'published_at' => now()])->save();
        }

        $this->example($provider, $service, $owner, 'phase04-issued@example.invalid', 'VN-DEMO-ISSUED', 'issued', 'fixed', $rateVersions[array_key_first($rateVersions)], 12900, now()->addDays(14));
        $this->example($provider, $service, $owner, 'phase04-expired@example.invalid', 'VN-DEMO-EXPIRED', 'expired', 'fixed', $rateVersions[array_key_first($rateVersions)], 12900, now()->subDay());
        $accepted = $this->example($provider, $service, $owner, 'phase04-accepted@example.invalid', 'VN-DEMO-ACCEPTED', 'accepted', 'manual', $rateVersions[array_key_first($rateVersions)], 13400, now()->addDays(7));
        if (! QuotationAcceptance::query()->where('quotation_id', $accepted->getKey())->exists()) {
            QuotationAcceptance::query()->create(['quotation_id' => $accepted->getKey(), 'quotation_revision_id' => $accepted->revisions()->value('id'),
                'customer_user_id' => null, 'accepted_amount_minor' => 13400, 'currency' => 'GBP', 'terms_version' => 'vanora-quote-1', 'accepted_at' => now()]);
        }
    }

    private function example(Organisation $provider, OrganisationService $service, User $owner, string $email, string $number, string $status, string $type, RateCardVersion $rate, int $amount, Carbon $validUntil): Quotation
    {
        $request = QuoteRequest::query()->where('provider_organisation_id', $provider->getKey())->where('contact_email', $email)->first();
        if (! $request) {
            $request = QuoteRequest::query()->create(['provider_organisation_id' => $provider->getKey(), 'contact_name' => 'Preston demo customer',
                'contact_email' => $email, 'contact_phone' => null, 'channel' => 'platform', 'transport_service_id' => $service->transport_service_id,
                'journey' => ['collection' => ['postcode' => 'PR1 2AR', 'longitude' => -2.703, 'latitude' => 53.763],
                    'delivery' => ['postcode' => 'PR2 3AB', 'longitude' => -2.680, 'latitude' => 53.780]],
                'preferred_date' => now()->addDays(5)->toDateString(), 'preferred_time_window' => '09:00–12:00',
                'instructions' => 'Seeded demonstration request.', 'collection_access' => ['property_type' => 'house', 'floor_level' => 0, 'stairs' => false, 'lift_available' => false, 'lift_suitable' => null, 'parking_available' => true, 'walking_distance_metres' => 0],
                'delivery_access' => ['property_type' => 'flat', 'floor_level' => 1, 'stairs' => true, 'lift_available' => true, 'lift_suitable' => true, 'parking_available' => true, 'walking_distance_metres' => 10], 'status' => 'submitted', 'inventory_confirmed' => true,
                'contact_verified_at' => now()]);
            $request->items()->create(['source' => 'standard', 'snapshot_code' => 'phase04-demo-box', 'snapshot_name' => 'Moving box',
                'snapshot' => ['dimensions_mm' => [500, 350, 300], 'weight_grams' => 12000, 'fragile' => false], 'quantity' => 12,
                'length_mm' => 500, 'width_mm' => 350, 'height_mm' => 300, 'weight_grams' => 12000, 'weight_known' => true,
                'measurement_source' => 'catalogue_estimate', 'stackable' => true, 'fragile' => false, 'requires_disassembly' => false, 'handling_requirements' => [], 'manual_review_required' => false]);
        }
        $existing = Quotation::query()->where('provider_organisation_id', $provider->getKey())->where('quote_number', $number)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($provider, $owner, $request, $number, $status, $type, $rate, $amount, $validUntil): Quotation {
            $quotation = Quotation::query()->create(['provider_organisation_id' => $provider->getKey(), 'quote_request_id' => $request->getKey(),
                'quote_number' => $number, 'latest_revision' => 1, 'status' => 'draft', 'created_by' => $owner->getKey()]);
            $revision = QuotationRevision::query()->create(['quotation_id' => $quotation->getKey(), 'revision_number' => 1,
                'type' => $type, 'status' => 'draft', 'currency' => 'GBP', 'subtotal_minor' => $amount, 'discount_minor' => 0, 'tax_minor' => 0,
                'total_minor' => $amount, 'rate_card_version_id' => $rate->getKey(),
                'snapshot' => ['schema_version' => 1, 'inventory_confirmed' => true, 'quote_request' => ['public_id' => $request->public_id,
                    'journey' => $request->journey, 'preferred_date' => $request->preferred_date?->toDateString()],
                    'inventory' => $request->items()->get()->map(fn ($item) => ['snapshot_name' => $item->snapshot_name, 'quantity' => $item->quantity,
                        'length_mm' => $item->length_mm, 'width_mm' => $item->width_mm, 'height_mm' => $item->height_mm, 'weight_grams' => $item->weight_grams])->all(),
                    'pricing' => ['currency' => 'GBP', 'subtotal_minor' => $amount, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => $amount,
                        'assumptions' => ['Seeded demonstration data; resource availability is not reserved.'], 'manual_review_reasons' => []]],
                'terms_version' => 'vanora-quote-1', 'customer_terms' => 'Accepting a quotation does not create a booking or take payment.',
                'valid_until' => $validUntil, 'created_by' => $owner->getKey()]);
            QuotationLineItem::query()->create(['quotation_revision_id' => $revision->getKey(), 'position' => 0, 'code' => 'base_service',
                'description' => 'Preston transport service', 'quantity' => '1', 'unit' => 'job', 'unit_rate_minor' => $amount,
                'net_minor' => $amount, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => $amount, 'metadata' => []]);
            $revision->forceFill(['status' => $status === 'expired' ? 'expired' : 'issued', 'issued_at' => now()])->save();
            $quotation->forceFill(['status' => $status])->save();

            return $quotation->load('revisions');
        });
    }
}
