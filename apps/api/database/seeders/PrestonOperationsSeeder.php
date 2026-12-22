<?php

namespace Database\Seeders;

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Models\AccessRole;
use App\Models\Depot;
use App\Models\EquipmentType;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\OrganisationService;
use App\Models\TransportService;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Models\WorkforceProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class PrestonOperationsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || ! (bool) env('VANORA_SEED_OPERATIONAL_DEMO', false)) {
            throw new RuntimeException('Preston operational demo seeding requires local/testing and VANORA_SEED_OPERATIONAL_DEMO=true.');
        }
        $email = mb_strtolower(trim((string) env('VANORA_DEMO_OWNER_EMAIL', '')));
        $owner = $email === '' ? null : User::query()->where('email', $email)->whereNotNull('email_verified_at')->first();
        if (! $owner) {
            throw new RuntimeException('Set VANORA_DEMO_OWNER_EMAIL to an existing verified development account.');
        }

        $demo = $this->organisation($owner, 'vanora-preston-demo', 'Man with a Van — Preston & Lancashire (Demo)');
        if (! Organisation::query()->where('slug', 'vanora-isolation-demo')->exists()) {
            $this->organisation($owner, 'vanora-isolation-demo', 'Vanora Isolation Demo');
        }
        $this->seedOperations($demo, $owner);
        $this->seedWebsiteDraft($demo);
    }

    private function seedWebsiteDraft(Organisation $organisation): void
    {
        if (DB::table('organisation_website_settings')->where('organisation_id', $organisation->getKey())->exists()) {
            return;
        }

        DB::table('organisation_website_settings')->insert([
            'organisation_id' => $organisation->getKey(),
            'brand_name' => 'Man with a Van — Preston & Lancashire (Demonstration)',
            'service_area_label' => 'Preston and surrounding Lancashire areas (illustrative)',
            'tagline' => 'A fictional development preview for Vanora platform demonstrations.',
            'headline' => 'A demonstration moving and delivery service',
            'supporting_text' => 'This unpublished demo contains fictional services, vehicles, schedules and prices. Replace every detail with business-approved information before launch.',
            'brand_palette' => 'mva_blue_lime',
            'meta_description' => 'Unpublished demonstration website. All business information is fictional.',
            'contact_email' => 'demo@vanora.test',
            'about_content' => 'DEMONSTRATION ONLY. This tenant and all sample services, fleet, availability, rates and quotations are fictional software fixtures. No real transport service is offered.',
            'privacy_content' => 'Demonstration content only; replace with a business and legal reviewer approved privacy notice before publication.',
            'terms_content' => 'Demonstration content only; replace with approved terms, cancellation information and payment arrangements before publication.',
            'cancellation_content' => 'DEMONSTRATION ONLY. No real cancellation policy is represented. Replace this text with business-owner and legal-review approved cancellation information before launch.',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function organisation(User $owner, string $slug, string $name): Organisation
    {
        $existing = Organisation::query()->where('slug', $slug)->first();
        if ($existing) {
            $isActiveOwner = OrganisationMembership::query()->where('organisation_id', $existing->getKey())
                ->where('user_id', $owner->getKey())->where('status', 'active')
                ->whereHas('role', fn ($query) => $query->where('key', 'organisation.owner'))
                ->exists();
            if ((int) $existing->created_by !== $owner->getKey() && ! $isActiveOwner) {
                throw new RuntimeException("Reserved demo organisation {$slug} belongs to another account.");
            }

            return $existing;
        }

        return app(RegisterOrganisation::class)->handle($owner, ['name' => $name, 'slug' => $slug, 'type' => 'transport_company', 'contact_email' => $owner->email], null);
    }

    private function seedOperations(Organisation $organisation, User $owner): void
    {
        DB::transaction(function () use ($organisation, $owner): void {
            $orgId = $organisation->getKey();
            $membership = OrganisationMembership::query()->where('organisation_id', $orgId)->where('user_id', $owner->getKey())->firstOrFail();
            $depot = Depot::query()->where('organisation_id', $orgId)->where('reference', 'PRESTON-01')->first();
            if (! $depot) {
                $depot = new Depot;
                $depot->forceFill(['organisation_id' => $orgId, 'name' => 'Preston operating base', 'reference' => 'PRESTON-01', 'address_line_1' => '1 Market Street', 'city' => 'Preston', 'county' => 'Lancashire', 'postcode' => 'PR1 2AR', 'country_code' => 'GB', 'timezone' => 'Europe/London', 'status' => 'active', 'is_primary' => true])->save();
                DB::update('UPDATE depots SET location = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?', [-2.703, 53.763, $depot->getKey()]);
            }
            $vehicleTypes = VehicleType::query()->whereIn('code', ['medium-van', 'large-van', 'luton-van'])->get()->keyBy('code');
            foreach (['medium-van', 'large-van', 'luton-van'] as $typeCode) {
                if (! $vehicleTypes->has($typeCode)) {
                    throw new RuntimeException("Required demo vehicle category {$typeCode} is missing; run the operational catalogue seeder first.");
                }
            }
            $serviceCodes = ['single-item-delivery', 'furniture-delivery', 'small-house-removals', 'student-removals',
                'office-relocations', 'marketplace-collection', 'business-delivery', 'small-part-load-removals'];
            foreach ($serviceCodes as $displayOrder => $code) {
                $service = TransportService::query()->where('code', $code)->where('is_active', true)->first();
                if (! $service) {
                    continue;
                }
                $organisationService = OrganisationService::query()->firstOrNew(['organisation_id' => $orgId, 'transport_service_id' => $service->getKey()]);
                if (! $organisationService->exists) {
                    $organisationService->forceFill(['organisation_id' => $orgId, 'transport_service_id' => $service->getKey(), 'is_enabled' => true,
                        'minimum_crew_size' => 1, 'website_visible' => true, 'website_title' => $service->name,
                        'website_display_order' => $displayOrder, 'public_description' => 'Illustrative service content. Confirm the actual scope, availability and price with the provider before booking.'])->save();
                }
                $organisationService->vehicleTypes()->syncWithoutDetaching($vehicleTypes->pluck('id'));
                foreach ([
                    'medium-van' => ['Medium demo van', 'Illustrative small-load category', []],
                    'large-van' => ['Large demo van', 'Illustrative furniture category', ['securing straps (illustrative)']],
                    'luton-van' => ['Luton demo van', 'Illustrative larger-load category', ['tail lift (illustrative)']],
                ] as $typeCode => [$title, $capacity, $equipment]) {
                    $type = $vehicleTypes->get($typeCode);
                    if ($type) {
                        DB::table('organisation_service_vehicle_types')->where('organisation_service_id', $organisationService->getKey())
                            ->where('vehicle_type_id', $type->getKey())->update(['website_title' => $title, 'website_capacity_label' => $capacity,
                                'website_description' => 'Fictional local demo vehicle category. Suitability and availability are checked after inventory confirmation.',
                                'website_equipment' => json_encode($equipment, JSON_THROW_ON_ERROR), 'website_display_order' => (int) ($type->display_order ?? 0)]);
                    }
                }
            }
            if (! DB::table('service_areas')->where('organisation_id', $orgId)->exists()) {
                DB::table('service_areas')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $orgId, 'depot_id' => $depot->getKey(), 'name' => 'Preston local radius', 'coverage_type' => 'radius', 'purpose' => 'both', 'radius_metres' => 25000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('service_areas')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $orgId, 'name' => 'PR outward coverage', 'coverage_type' => 'postcode', 'purpose' => 'both', 'postcode_pattern' => 'PR1', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
            $fleet = [];
            foreach ([
                ['DEMO-VAN-01', 'medium-van', 3000, 1700, 1700, 1200000],
                ['DEMO-VAN-02', 'large-van', 3500, 1750, 1850, 1350000],
                ['DEMO-VAN-03', 'luton-van', 4100, 2000, 2100, 1000000],
            ] as [$registration, $typeCode, $length, $width, $height, $payload]) {
                $vehicle = Vehicle::query()->where('organisation_id', $orgId)->where('registration_number', $registration)->first();
                if (! $vehicle) {
                    $vehicle = new Vehicle;
                    $vehicle->forceFill(['organisation_id' => $orgId, 'depot_id' => $depot->getKey(), 'vehicle_type_id' => $vehicleTypes->get($typeCode)->getKey(), 'registration_number' => $registration, 'manufacturer' => 'Illustrative', 'model' => 'Demo '.$typeCode, 'status' => 'active', 'capacity_verified' => true, 'internal_length_mm' => $length, 'internal_width_mm' => $width, 'internal_height_mm' => $height, 'door_width_mm' => (int) ($width - 200), 'door_height_mm' => (int) ($height - 200), 'usable_payload_grams' => $payload, 'gross_vehicle_weight_grams' => 3500000, 'website_visible' => true, 'notes' => 'Fictional development fixture; measurements are illustrative and not for operational use.'])->save();
                } else {
                    $vehicle->forceFill(['website_visible' => true])->save();
                }
                $fleet[$registration] = $vehicle;
            }
            foreach ($fleet as $vehicle) {
                if ($vehicle->status === 'retired' || ! $vehicle->capacity_verified) {
                    throw new RuntimeException('Reserved demo vehicle state is no longer eligible; refusing to alter operator-managed records.');
                }
            }
            $vehicle = $fleet['DEMO-VAN-01'];
            $equipment = EquipmentType::query()->where('code', 'securing-straps')->first();
            if ($equipment) {
                DB::table('vehicle_equipment')->insertOrIgnore(['vehicle_id' => $vehicle->getKey(), 'equipment_type_id' => $equipment->getKey(), 'quantity' => 8]);
            }
            $profiles = [];
            $profiles[] = [$membership, $vehicle, true, true];
            foreach ([['demo-driver-one@vanora.test', 'Demo', 'Driver One', $fleet['DEMO-VAN-02'], true, Hash::make(Str::random(64))], ['demo-driver-two@vanora.test', 'Demo', 'Driver Two', $fleet['DEMO-VAN-03'], true, Hash::make(Str::random(64))], ['demo-loader@vanora.test', 'Demo', 'Loader', $vehicle, false, Hash::make(Str::random(64))], ['driver@manwithavan.test', 'Man with a Van', 'Demo Driver', $fleet['DEMO-VAN-02'], true, (string) env('VANORA_DEMO_DRIVER_PASSWORD', '')]] as [$demoEmail, $firstName, $lastName, $defaultVehicle, $canDrive, $demoPassword]) {
                if ($demoPassword === '' || strlen($demoPassword) < 20) {
                    throw new RuntimeException('Configure VANORA_DEMO_DRIVER_PASSWORD with at least 20 characters in the ignored local environment file.');
                }
                $demoUser = User::query()->where('email', $demoEmail)->first();
                if ($demoUser === null) {
                    $demoUser = new User;
                    $demoUser->forceFill(['public_id' => (string) Str::ulid(), 'email' => $demoEmail, 'name' => $firstName.' '.$lastName,
                        'first_name' => $firstName, 'last_name' => $lastName, 'password' => $demoPassword]);
                    $demoUser->save();
                }
                if ($demoUser->wasRecentlyCreated) {
                    $demoUser->forceFill(['email_verified_at' => now(), 'status' => 'active'])->save();
                } elseif ($demoUser->first_name !== $firstName || $demoUser->last_name !== $lastName
                    || $demoUser->email_verified_at === null || $demoUser->status->value !== 'active') {
                    throw new RuntimeException("Reserved demo account {$demoEmail} already exists with operator-managed details; refusing to change it.");
                }
                $role = AccessRole::query()->where('key', $canDrive ? 'organisation.driver' : 'organisation.dispatcher')->firstOrFail();
                $demoMembership = OrganisationMembership::query()->where('organisation_id', $orgId)->where('user_id', $demoUser->getKey())->first();
                if ($demoMembership === null) {
                    $demoMembership = new OrganisationMembership;
                    $demoMembership->forceFill(['public_id' => (string) Str::ulid(), 'organisation_id' => $orgId,
                        'user_id' => $demoUser->getKey(), 'role_id' => $role->getKey(), 'status' => 'active', 'joined_at' => now()])->save();
                }
                if ($demoMembership->status->value !== 'active' || (int) $demoMembership->role_id !== (int) $role->getKey()) {
                    throw new RuntimeException("Demo account {$demoEmail} has an operator-managed membership; refusing to change it.");
                }
                $profiles[] = [$demoMembership, $defaultVehicle, $canDrive, ! $canDrive];
            }
            foreach ($profiles as [$personMembership, $defaultVehicle, $canDrive, $canLoad]) {
                $profile = WorkforceProfile::query()->where('organisation_id', $orgId)->where('membership_id', $personMembership->getKey())->first();
                if (! $profile) {
                    $profile = new WorkforceProfile;
                    $profile->forceFill(['organisation_id' => $orgId, 'membership_id' => $personMembership->getKey(), 'depot_id' => $depot->getKey(), 'can_drive' => $canDrive, 'can_load' => $canLoad, 'status' => 'active', 'driving_status' => $canDrive ? 'verified' : 'unverified', 'licence_categories' => $canDrive ? 'B' : null, 'licence_expires_on' => $canDrive ? now()->addYear()->toDateString() : null, 'default_vehicle_id' => $defaultVehicle->getKey(), 'notes' => 'Fictional operational demo profile.'])->save();
                }
                if ($canDrive && ! DB::table('driver_vehicle_authorisations')->where('organisation_id', $orgId)->where('workforce_profile_id', $profile->getKey())->where('vehicle_id', $defaultVehicle->getKey())->exists()) {
                    DB::table('driver_vehicle_authorisations')->insert(['organisation_id' => $orgId, 'workforce_profile_id' => $profile->getKey(), 'vehicle_id' => $defaultVehicle->getKey(), 'status' => 'active', 'effective_on' => now()->toDateString(), 'expires_on' => now()->addYear()->toDateString(), 'authorised_by' => $owner->getKey(), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            foreach ($profiles as [$personMembership, $defaultVehicle]) {
                $profile = WorkforceProfile::query()->where('organisation_id', $orgId)->where('membership_id', $personMembership->getKey())->firstOrFail();
                foreach (['vehicle' => $defaultVehicle->getKey(), 'workforce' => $profile->getKey()] as $resource => $id) {
                    if (! DB::table('working_intervals')->where('organisation_id', $orgId)->where('resource_type', $resource)->where('resource_id', $id)->exists()) {
                        foreach ([0, 1, 2, 3, 4, 5, 6] as $weekday) {
                            DB::table('working_intervals')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $orgId, 'resource_type' => $resource, 'resource_id' => $id, 'weekday' => $weekday, 'starts_at_local' => '08:00', 'ends_at_local' => '17:00', 'overnight' => false, 'timezone' => 'Europe/London', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                        }
                    }
                }
            }
            $maintenance = $fleet['DEMO-VAN-03'];
            if (! DB::table('availability_exceptions')->where('organisation_id', $orgId)->where('resource_type', 'vehicle')->where('resource_id', $maintenance->getKey())->where('reason', 'Demo planned maintenance')->exists()) {
                DB::table('availability_exceptions')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $orgId, 'resource_type' => 'vehicle', 'resource_id' => $maintenance->getKey(), 'kind' => 'unavailable', 'reason' => 'Demo planned maintenance', 'starts_at' => now()->addDays(30)->startOfDay(), 'ends_at' => now()->addDays(30)->startOfDay()->addHours(3), 'created_at' => now(), 'updated_at' => now()]);
            }
            $holiday = $profiles[1][0];
            $holidayProfile = WorkforceProfile::query()->where('organisation_id', $orgId)->where('membership_id', $holiday->getKey())->firstOrFail();
            if (! DB::table('availability_exceptions')->where('organisation_id', $orgId)->where('resource_type', 'workforce')->where('resource_id', $holidayProfile->getKey())->where('reason', 'Demo driver holiday')->exists()) {
                DB::table('availability_exceptions')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $orgId, 'resource_type' => 'workforce', 'resource_id' => $holidayProfile->getKey(), 'kind' => 'unavailable', 'reason' => 'Demo driver holiday', 'starts_at' => now()->addDays(60)->startOfDay(), 'ends_at' => now()->addDays(65)->startOfDay(), 'created_at' => now(), 'updated_at' => now()]);
            }
            if (! DB::table('compliance_requirements')->where('organisation_id', $orgId)->exists()) {
                foreach (['operator-insurance' => 'organisation', 'vehicle-insurance' => 'vehicle', 'driving-licence' => 'workforce'] as $code => $subject) {
                    $typeId = DB::table('compliance_document_types')->where('code', $code)->value('id');
                    if ($typeId) {
                        DB::table('compliance_requirements')->insert(['organisation_id' => $orgId, 'document_type_id' => $typeId, 'subject_type' => $subject, 'is_required' => true, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
            foreach ([
                ['operator-insurance', 'organisation', $orgId, 'ILLUSTRATIVE-ONLY-operator-policy.pdf', now()->addDays(90)->toDateString()],
                ['vehicle-insurance', 'vehicle', $vehicle->getKey(), 'ILLUSTRATIVE-ONLY-vehicle-policy.pdf', now()->addDays(20)->toDateString()],
            ] as [$typeCode, $subjectType, $subjectId, $filename, $expiry]) {
                $typeId = DB::table('compliance_document_types')->where('code', $typeCode)->value('id');
                if (! $typeId || DB::table('compliance_documents')->where('organisation_id', $orgId)->where('document_type_id', $typeId)->where('subject_type', $subjectType)->where('subject_id', $subjectId)->exists()) {
                    continue;
                }
                $documentId = (string) Str::ulid();
                $key = $orgId.'/'.$documentId;
                $contents = $this->illustrativePdf($filename);
                if (! Storage::disk('compliance')->put($key, $contents)) {
                    throw new RuntimeException('Could not create the fictional private compliance fixture.');
                }
                DB::table('compliance_documents')->insert(['public_id' => $documentId, 'organisation_id' => $orgId, 'document_type_id' => $typeId,
                    'subject_type' => $subjectType, 'subject_id' => $subjectId, 'storage_key' => $key, 'original_filename' => $filename,
                    'mime_type' => 'application/pdf', 'size_bytes' => strlen($contents), 'sha256' => hash('sha256', $contents),
                    'status' => 'verified', 'expires_on' => $expiry, 'reviewed_by' => $owner->getKey(), 'reviewed_at' => now(),
                    'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    private function illustrativePdf(string $title): string
    {
        $label = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $title);
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $stream = "BT /F1 12 Tf 72 720 Td (VANORA DEVELOPMENT FIXTURE - NOT VALID FOR REAL OPERATIONS) Tj 0 -24 Td ({$label}) Tj ET";
        $objects[] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
        $pdf = "%PDF-1.4\n%Vanora fictional development fixture\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
