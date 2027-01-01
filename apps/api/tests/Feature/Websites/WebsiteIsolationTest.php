<?php

use App\Domains\Geography\PostcodeGeocoder;
use App\Domains\Geography\PostcodeLookupUnavailable;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Outbox\DeliverOutboxEvent;
use App\Domains\Security\Jobs\ScanStoredMedia;
use App\Domains\Security\MalwareScanner;
use App\Mail\PublicContactEnquiryMail;
use App\Models\OrganisationService;
use App\Models\TransportService;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function activeWebsiteOrganisation(string $name, string $slug): array
{
    $owner = User::factory()->create();
    $organisation = app(RegisterOrganisation::class)->handle($owner, ['name' => $name, 'slug' => $slug, 'type' => 'transport_company'], null);
    DB::table('organisations')->where('id', $organisation->getKey())->update(['status' => 'active', 'verification_status' => 'approved']);
    $organisation->refresh();

    return [$owner, $organisation];
}

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
});

it('resolves only exact published verified hosts and never trusts an organisation id override', function (): void {
    [, $first] = activeWebsiteOrganisation('North Star Moves', 'north-star-moves');
    [, $second] = activeWebsiteOrganisation('South Coast Moves', 'south-coast-moves');
    $firstHost = 'north-'.Str::lower(Str::random(8)).'.test';
    $secondHost = 'south-'.Str::lower(Str::random(8)).'.test';
    foreach ([[$first, $firstHost, true], [$second, $secondHost, true]] as [$organisation, $hostname, $verified]) {
        DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'brand_name' => $organisation->name,
            'service_area_label' => null, 'tagline' => null, 'headline' => null, 'supporting_text' => null, 'brand_palette' => 'mva_blue_lime',
            'meta_description' => null, 'contact_email' => null, 'contact_phone' => null, 'whatsapp_phone' => null,
            'about_content' => null, 'privacy_content' => null, 'terms_content' => null,
            'cancellation_content' => $organisation === $first ? 'Contact the provider before cancelling.' : null,
            'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(), 'verification_token_hash' => hash('sha256', 'proof'),
            'verified_at' => $verified ? now() : null, 'is_active' => $verified, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->getJson('/api/v1/public/websites/resolve?hostname='.$firstHost.'&organisation_id='.$second->public_id)->assertOk()
        ->assertJsonPath('data.name', 'North Star Moves')->assertJsonPath('data.hostname', $firstHost)
        ->assertJsonPath('data.cancellation_content', 'Contact the provider before cancelling.');
    $this->getJson('/api/v1/public/websites/resolve?hostname='.$secondHost.'&organisation_id='.$first->public_id)->assertOk()
        ->assertJsonPath('data.name', 'South Coast Moves');
    $this->getJson('/api/v1/public/websites/resolve?hostname=unregistered-'.Str::lower(Str::random(8)).'.test&organisation_id='.$first->public_id)->assertNotFound();
});

it('resolves a local preview only through the explicit exact hostname allowlist', function (): void {
    [, $organisation] = activeWebsiteOrganisation('Preview Provider', 'preview-provider');
    DB::table('organisations')->where('id', $organisation->getKey())->update(['verification_status' => 'pending']);
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'brand_name' => 'Preview Provider',
        'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
    config(['websites.preview_hosts' => ['mva-preview.localhost' => $organisation->public_id,
        'untrusted.example.test' => $organisation->public_id]]);

    $this->getJson('/api/v1/public/websites/resolve?hostname=mva-preview.localhost')->assertOk()
        ->assertJsonPath('data.preview', true)->assertJsonPath('data.name', 'Preview Provider');
    $this->getJson('/api/v1/public/websites/resolve?hostname=other.localhost&organisation_id='.$organisation->public_id)->assertNotFound();
    $this->getJson('/api/v1/public/websites/resolve?hostname=untrusted.example.test')->assertNotFound();
    $this->postJson('/api/v1/public/websites/MVA-PREVIEW.LOCALHOST:8443/coverage/check', ['collection_postcode' => 'PR1 2AB', 'delivery_postcode' => 'PR1 2AB'])
        ->assertOk()->assertJsonPath('data.reservation_created', false);
    $this->postJson('/api/v1/public/websites/127.0.0.1/availability/check', ['starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDay()->addHour()->toIso8601String()])
        ->assertNotFound();
});

it('stores a public contact enquiry for the resolved tenant and emails its active owner', function (): void {
    Mail::fake();
    [$owner, $organisation] = activeWebsiteOrganisation('Contact Preview', 'contact-preview');
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'brand_name' => 'Contact Preview',
        'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
    config(['websites.preview_hosts' => ['contact-preview.localhost' => $organisation->public_id]]);

    $response = $this->postJson('/api/v1/public/websites/contact-preview.localhost/contact-enquiries', [
        'name' => 'A Customer', 'email' => 'customer@example.test', 'phone' => '07383719954',
        'subject' => 'Sofa collection', 'message' => 'Could you collect a sofa in Preston this week?',
        'organisation_id' => '01J00000000000000000000000',
    ])->assertCreated()->assertJsonPath('data.status', 'received');
    $enquiryId = $response->json('data.id');
    $this->assertDatabaseHas('public_contact_enquiries', [
        'public_id' => $enquiryId, 'organisation_id' => $organisation->getKey(), 'email' => 'customer@example.test',
    ]);
    $event = DB::table('outbox_events')->where('event_type', 'website.contact-enquiry.created.v1')->where('aggregate_id', $enquiryId)->firstOrFail();
    DB::table('outbox_events')->where('id', $event->id)->update(['status' => 'processing', 'attempts' => 1]);

    app(DeliverOutboxEvent::class)->handle($event->id, 1);

    Mail::assertSent(PublicContactEnquiryMail::class, fn (PublicContactEnquiryMail $mail): bool => $mail->hasTo($owner->email)
        && $mail->enquiry['email'] === 'customer@example.test'
        && str_contains($mail->render(), 'New website enquiry for Contact Preview'));
    expect(DB::table('outbox_events')->where('id', $event->id)->value('status'))->toBe('processed');
});

it('consumes persisted inventory lifecycle events without attempting email delivery', function (): void {
    Mail::fake();
    [, $organisation] = activeWebsiteOrganisation('Inventory Event Preview', 'inventory-event-preview');

    foreach ([
        ['inventory.analysis.completed.v1', 'inventory_analysis', ['analysis_id' => (string) Str::ulid(), 'status' => 'completed', 'suggestion_count' => 1]],
        ['inventory.confirmed.v1', 'quote_request', ['quote_request_id' => (string) Str::ulid(), 'inventory_confirmed' => true,
            'item_count' => 1, 'actor_type' => 'customer']],
    ] as [$type, $aggregateType, $payload]) {
        $eventId = (string) Str::ulid();
        DB::table('outbox_events')->insert([
            'id' => $eventId, 'event_type' => $type, 'aggregate_type' => $aggregateType,
            'aggregate_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(),
            'payload_version' => 1, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'status' => 'processing', 'available_at' => now(), 'attempts' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        app(DeliverOutboxEvent::class)->handle($eventId, 1);

        $result = DB::table('outbox_events')->where('id', $eventId)->first(['status', 'last_error']);
        expect($result->status)->toBe('processed', $type.' outbox failure: '.($result->last_error ?? 'no diagnostic stored'));
    }

    Mail::assertSentCount(0);
});

it('accepts a phone-only public contact enquiry when the customer has no email address', function (): void {
    [, $organisation] = activeWebsiteOrganisation('Phone Contact Preview', 'phone-contact-preview');
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'brand_name' => 'Phone Contact Preview',
        'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
    config(['websites.preview_hosts' => ['phone-contact-preview.localhost' => $organisation->public_id]]);

    $response = $this->postJson('/api/v1/public/websites/phone-contact-preview.localhost/contact-enquiries', [
        'name' => 'Phone Customer', 'phone' => '07700900123', 'subject' => 'Moving question',
        'message' => 'Please call me about moving a sofa next week.',
    ])->assertCreated()->assertJsonPath('data.status', 'received');

    $this->assertDatabaseHas('public_contact_enquiries', [
        'public_id' => $response->json('data.id'), 'organisation_id' => $organisation->getKey(),
        'email' => null, 'phone' => '07700900123',
    ]);
});

it('authorizes automatic TLS only for verified published tenant hosts and manages primary host safely', function (): void {
    [$owner, $organisation] = activeWebsiteOrganisation('Domain Operator', 'domain-operator');
    [$otherOwner, $other] = activeWebsiteOrganisation('Other Domain Operator', 'other-domain-operator');
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_settings')->insert(['organisation_id' => $other->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    foreach (['mav-with-a-van.co.uk', 'www.mav-with-a-van.co.uk'] as $hostname) {
        DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(),
            'verification_token_hash' => hash('sha256', 'proof'), 'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('organisation_website_domains')->insert(['hostname' => 'unverified.example.co.uk', 'organisation_id' => $other->getKey(),
        'verification_token_hash' => hash('sha256', 'proof'), 'verified_at' => null, 'is_active' => false, 'created_at' => now(), 'updated_at' => now()]);

    $this->get('/api/v1/public/websites/tls-authorize?domain=mav-with-a-van.co.uk')->assertNoContent();
    $this->get('/api/v1/public/websites/tls-authorize?domain=www.mav-with-a-van.co.uk')->assertNoContent();
    $this->get('/api/v1/public/websites/tls-authorize?domain=unverified.example.co.uk')->assertNotFound();
    $this->get('/api/v1/public/websites/tls-authorize?domain=unknown.example.co.uk')->assertNotFound();
    config(['websites.platform_domain' => 'vanora-fallback.test']);
    $fallback = 'domain-operator.vanora-fallback.test';
    $this->get('/api/v1/public/websites/tls-authorize?domain='.$fallback)->assertNoContent();
    $this->getJson('/api/v1/public/websites/resolve?hostname='.$fallback)->assertOk()->assertJsonPath('data.organisation_id', $organisation->public_id);

    $this->actingAs($owner, 'web')->postJson('/api/v1/organisations/'.$organisation->public_id.'/website/domains/www.mav-with-a-van.co.uk/primary', [])->assertOk();
    $this->assertDatabaseHas('organisation_website_domains', ['hostname' => 'www.mav-with-a-van.co.uk', 'is_primary' => true]);
    $this->assertDatabaseHas('organisation_website_domains', ['hostname' => 'mav-with-a-van.co.uk', 'is_primary' => false]);
    $this->getJson('/api/v1/public/websites/resolve?hostname=mav-with-a-van.co.uk')->assertOk()->assertJsonPath('data.primary_hostname', 'www.mav-with-a-van.co.uk');
    $this->postJson('/api/v1/auth/login', [], ['Origin' => 'https://www.mav-with-a-van.co.uk'])
        ->assertUnprocessable()->assertHeader('Access-Control-Allow-Origin', 'https://www.mav-with-a-van.co.uk')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');

    $this->deleteJson('/api/v1/organisations/'.$organisation->public_id.'/website/domains/www.mav-with-a-van.co.uk')->assertNoContent();
    $this->assertDatabaseHas('organisation_website_domains', ['hostname' => 'mav-with-a-van.co.uk', 'is_primary' => true]);
    $this->actingAs($otherOwner, 'web')->postJson('/api/v1/organisations/'.$other->public_id.'/website/domains', ['hostname' => 'www.mav-with-a-van.co.uk'])->assertUnprocessable();
});

it('publishes configured service cards independently from operational service enablement', function (): void {
    [$owner, $organisation] = activeWebsiteOrganisation('Service Cards', 'service-cards');
    $service = TransportService::factory()->create();
    $configuration = OrganisationService::query()->forceCreate(['organisation_id' => $organisation->getKey(), 'transport_service_id' => $service->getKey(),
        'is_enabled' => true, 'website_visible' => true, 'public_description' => 'Tenant-authored move information.',
        'website_title' => 'Careful furniture moves', 'website_display_order' => 3]);
    $hostname = 'services-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'brand_name' => $organisation->name,
        'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(), 'verification_token_hash' => hash('sha256', 'proof'),
        'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

    $this->getJson('/api/v1/public/websites/resolve?hostname='.$hostname)->assertOk()
        ->assertJsonStructure(['data' => ['services' => [], 'areas' => [], 'reviews' => [], 'media' => [], 'fleet' => []]])
        ->assertJsonPath('data.services.0.description', 'Tenant-authored move information.')
        ->assertJsonPath('data.services.0.title', 'Careful furniture moves')
        ->assertJsonPath('data.services.0.display_order', 3);
    $this->actingAs($owner, 'web')->patchJson('/api/v1/organisations/'.$organisation->public_id.'/services/'.$configuration->public_id, ['website_visible' => false])->assertOk();
    $this->getJson('/api/v1/public/websites/resolve?hostname='.$hostname)->assertOk()->assertJsonCount(0, 'data.services');
    expect($configuration->fresh()->is_enabled)->toBeTrue();
});

it('publishes only verified tenant vehicles with operator-authored fleet guidance', function (): void {
    [$owner, $organisation] = activeWebsiteOrganisation('Fleet Website', 'fleet-website');
    $service = TransportService::factory()->create();
    $vehicleType = VehicleType::factory()->create(['name' => 'Medium van']);
    $configuration = OrganisationService::query()->forceCreate(['organisation_id' => $organisation->getKey(), 'transport_service_id' => $service->getKey(),
        'is_enabled' => true, 'website_visible' => true]);
    DB::table('organisation_service_vehicle_types')->insert(['organisation_service_id' => $configuration->getKey(), 'vehicle_type_id' => $vehicleType->getKey()]);
    DB::table('vehicles')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(), 'depot_id' => null,
        'vehicle_type_id' => $vehicleType->getKey(), 'registration_number' => 'PRIVATE123', 'internal_length_mm' => 3000, 'internal_width_mm' => 1700,
        'internal_height_mm' => 1800, 'usable_payload_grams' => 1000000, 'capacity_verified' => true, 'website_visible' => true,
        'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    $hostname = 'fleet-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(), 'verification_token_hash' => hash('sha256', 'fleet'),
        'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($owner, 'web')->patchJson('/api/v1/organisations/'.$organisation->public_id.'/services/'.$configuration->public_id, [
        'vehicle_type_cards' => [['id' => $vehicleType->public_id, 'title' => 'Careful medium van', 'capacity_label' => 'Up to a small flat move, subject to item and access checks',
            'description' => 'Useful for furniture and boxed household items.', 'equipment' => ['Furniture blankets', 'Securing straps'], 'display_order' => 2]],
    ])->assertOk()->assertJsonPath('data.vehicle_types.0.website_capacity_label', 'Up to a small flat move, subject to item and access checks');

    $this->getJson('/api/v1/public/websites/resolve?hostname='.$hostname)->assertOk()
        ->assertJsonPath('data.fleet.0.name', 'Careful medium van')
        ->assertJsonPath('data.fleet.0.capacity_label', 'Up to a small flat move, subject to item and access checks')
        ->assertJsonPath('data.fleet.0.equipment.0', 'Furniture blankets')
        ->assertJsonMissing(['registration_number' => 'PRIVATE123']);
});

it('publishes a verified vehicle category when services use the unrestricted vehicle mapping', function (): void {
    [, $organisation] = activeWebsiteOrganisation('Unrestricted Fleet Website', 'unrestricted-fleet-website');
    $service = TransportService::factory()->create();
    $vehicleType = VehicleType::factory()->create(['name' => 'Luton van with tail lift']);
    OrganisationService::query()->forceCreate(['organisation_id' => $organisation->getKey(),
        'transport_service_id' => $service->getKey(), 'is_enabled' => true, 'website_visible' => true]);
    DB::table('vehicles')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(), 'depot_id' => null,
        'vehicle_type_id' => $vehicleType->getKey(), 'registration_number' => 'PRIVATE456', 'internal_length_mm' => 4080,
        'internal_width_mm' => 2025, 'internal_height_mm' => 2235, 'usable_payload_grams' => 754000,
        'capacity_verified' => true, 'website_visible' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    $hostname = 'unrestricted-fleet-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(),
        'verification_token_hash' => hash('sha256', 'unrestricted-fleet'), 'verified_at' => now(), 'is_active' => true,
        'created_at' => now(), 'updated_at' => now()]);

    $this->getJson('/api/v1/public/websites/resolve?hostname='.$hostname)->assertOk()
        ->assertJsonPath('data.fleet.0.name', 'Luton van with tail lift')
        ->assertJsonPath('data.fleet.0.capacity_label', 'Verified example load space 4.08 × 2.03 × 2.24 m · payload up to 754 kg')
        ->assertJsonMissing(['registration_number' => 'PRIVATE456']);
});

it('checks exact configured collection and delivery postcode coverage without making a reservation', function (): void {
    [, $organisation] = activeWebsiteOrganisation('Postcode Coverage', 'postcode-coverage');
    $hostname = 'coverage-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(), 'verification_token_hash' => hash('sha256', 'coverage'),
        'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([['PR1', 'collection'], ['BB1', 'delivery']] as [$pattern, $purpose]) {
        DB::table('service_areas')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(), 'name' => $purpose.' postcode area',
            'coverage_type' => 'postcode', 'purpose' => $purpose, 'postcode_pattern' => $pattern, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->getJson('/api/v1/public/websites/resolve?hostname='.$hostname)->assertOk()
        ->assertJsonPath('data.areas.0.name', 'collection postcode area')
        ->assertJsonMissingPath('data.areas.0.postcode_pattern');

    $this->postJson('/api/v1/public/websites/'.$hostname.'/coverage/check', ['collection_postcode' => 'pr1 2ab', 'delivery_postcode' => 'BB1 1AA'])
        ->assertOk()->assertJsonPath('data.coverage_status', 'covered')->assertJsonPath('data.reservation_created', false);
    $this->postJson('/api/v1/public/websites/'.$hostname.'/coverage/check', ['collection_postcode' => 'FY1 1AA', 'delivery_postcode' => 'BB1 1AA'])
        ->assertOk()->assertJsonPath('data.collection_status', 'outside_configured_coverage')->assertJsonPath('data.operator_confirmation_required', true);
});

it('uses the shared geographic coverage rules for public postcode checks', function (): void {
    [, $organisation] = activeWebsiteOrganisation('Radius Coverage', 'radius-coverage');
    $hostname = 'radius-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(),
        'verification_token_hash' => hash('sha256', 'coverage'), 'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $depotId = DB::table('depots')->insertGetId(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(), 'name' => 'Preston depot',
        'address_line_1' => '1 Test Street', 'city' => 'Preston', 'postcode' => 'PR2 6LY', 'status' => 'active',
        'is_primary' => true, 'location' => DB::raw('ST_SetSRID(ST_MakePoint(-2.703, 53.763), 4326)'),
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('service_areas')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(),
        'depot_id' => $depotId, 'name' => 'Preston radius', 'coverage_type' => 'radius', 'purpose' => 'both',
        'radius_metres' => 25000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->app->instance(PostcodeGeocoder::class, new class implements PostcodeGeocoder
    {
        public function locate(string $postcode, bool $permanent = false): array
        {
            return ['longitude' => -2.703, 'latitude' => 53.763];
        }
    });

    $this->postJson('/api/v1/public/websites/'.$hostname.'/coverage/check', ['collection_postcode' => 'PR2 6LY', 'delivery_postcode' => 'PR5 6TH'])
        ->assertOk()->assertJsonPath('data.coverage_status', 'covered')->assertJsonPath('data.collection_status', 'covered')
        ->assertJsonPath('data.delivery_status', 'covered')->assertJsonPath('data.reservation_created', false);
});

it('reports postcode provider outages distinctly from outside coverage', function (): void {
    [, $organisation] = activeWebsiteOrganisation('Unavailable Coverage', 'unavailable-coverage');
    $hostname = 'unavailable-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(),
        'verification_token_hash' => hash('sha256', 'coverage'), 'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $depotId = DB::table('depots')->insertGetId(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(),
        'name' => 'Preston depot', 'address_line_1' => '1 Test Street', 'city' => 'Preston', 'postcode' => 'PR2 6LY',
        'status' => 'active', 'location' => DB::raw('ST_SetSRID(ST_MakePoint(-2.703, 53.763), 4326)'),
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('service_areas')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(),
        'depot_id' => $depotId, 'name' => 'Preston radius', 'coverage_type' => 'radius', 'purpose' => 'both', 'radius_metres' => 25000,
        'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->app->instance(PostcodeGeocoder::class, new class implements PostcodeGeocoder
    {
        public function locate(string $postcode, bool $permanent = false): array
        {
            throw new PostcodeLookupUnavailable;
        }
    });

    $this->postJson('/api/v1/public/websites/'.$hostname.'/coverage/check', ['collection_postcode' => 'PR2 6LY', 'delivery_postcode' => 'PR5 6TH'])
        ->assertOk()->assertJsonPath('data.coverage_status', 'provider_unavailable')
        ->assertJsonPath('data.collection_status', 'provider_unavailable')->assertJsonPath('data.operator_confirmation_required', true);
});

it('returns privacy-safe public availability without reserving resources or accepting past slots', function (): void {
    [, $organisation] = activeWebsiteOrganisation('Availability Website', 'availability-website');
    $hostname = 'availability-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(), 'verification_token_hash' => hash('sha256', 'availability'),
        'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $start = now()->addDay()->startOfHour();
    $this->postJson('/api/v1/public/websites/'.$hostname.'/availability/check', ['starts_at' => $start->toIso8601String(), 'ends_at' => $start->copy()->addHours(3)->toIso8601String()])
        ->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.reservation_created', false)
        ->assertJsonMissingPath('data.driver_id')->assertJsonMissingPath('data.vehicle_id');
    expect(DB::table('resource_reservations')->where('organisation_id', $organisation->getKey())->count())->toBe(0);

    $past = now()->subHours(2);
    $this->postJson('/api/v1/public/websites/'.$hostname.'/availability/check', ['starts_at' => $past->toIso8601String(), 'ends_at' => $past->copy()->addHour()->toIso8601String()])->assertUnprocessable();
});

it('limits public named service areas and never exposes configured coverage geometry', function (): void {
    [, $organisation] = activeWebsiteOrganisation('Area Listings', 'area-listings');
    $hostname = 'areas-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(), 'verification_token_hash' => hash('sha256', 'areas'),
        'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

    foreach (range(1, 25) as $index) {
        DB::table('service_areas')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(), 'name' => sprintf('Area %02d', $index),
            'coverage_type' => 'postcode', 'purpose' => 'both', 'postcode_pattern' => 'PR'.$index, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->getJson('/api/v1/public/websites/resolve?hostname='.$hostname)->assertOk()->assertJsonCount(20, 'data.areas')
        ->assertJsonMissingPath('data.areas.0.postcode_pattern')->assertJsonMissingPath('data.areas.0.polygon');
});

it('invalidates a published website cache when an operator renames a service area', function (): void {
    [$owner, $organisation] = activeWebsiteOrganisation('Cached Area Provider', 'cached-area-provider');
    $hostname = 'cached-areas-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(), 'verification_token_hash' => hash('sha256', 'cached-areas'),
        'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $areaId = (string) Str::ulid();
    DB::table('service_areas')->insert(['public_id' => $areaId, 'organisation_id' => $organisation->getKey(), 'name' => 'Old public area',
        'coverage_type' => 'postcode', 'purpose' => 'both', 'postcode_pattern' => 'PR1', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

    $this->getJson('/api/v1/public/websites/resolve?hostname='.$hostname)->assertOk()->assertJsonPath('data.areas.0.name', 'Old public area');
    $this->actingAs($owner, 'web')->patchJson('/api/v1/organisations/'.$organisation->public_id.'/service-areas/'.$areaId, ['name' => 'New public area'])->assertOk();
    $this->getJson('/api/v1/public/websites/resolve?hostname='.$hostname)->assertOk()->assertJsonPath('data.areas.0.name', 'New public area');
});

it('scopes website settings and media management to the active membership permission', function (): void {
    [$ownerA, $organisationA] = activeWebsiteOrganisation('Website A', 'website-a');
    [$ownerB, $organisationB] = activeWebsiteOrganisation('Website B', 'website-b');
    $this->actingAs($ownerA, 'web');
    $this->patchJson('/api/v1/organisations/'.$organisationA->public_id.'/website', [
        'brand_name' => 'Website A', 'tagline' => 'Moving sorted.', 'meta_description' => 'A provider-owned website.', 'status' => 'draft',
        'business_address' => '1 Market Street, Preston', 'opening_hours' => ['Monday–Friday: 09:00–17:00'],
        'social_links' => ['instagram' => 'https://instagram.com/example'], 'google_business_profile_url' => 'https://g.page/example',
    ])->assertOk()->assertJsonPath('data.brand_name', 'Website A');
    $this->getJson('/api/v1/organisations/'.$organisationA->public_id.'/website')->assertOk()
        ->assertJsonPath('data.settings.opening_hours.0', 'Monday–Friday: 09:00–17:00')
        ->assertJsonPath('data.settings.social_links.instagram', 'https://instagram.com/example');
    $this->getJson('/api/v1/organisations/'.$organisationB->public_id.'/website')->assertNotFound();
    $this->postJson('/api/v1/organisations/'.$organisationB->public_id.'/website/domains', ['hostname' => 'evil.example.test'])->assertNotFound();
    $this->assertDatabaseHas('organisation_website_settings', ['organisation_id' => $organisationA->getKey(), 'brand_name' => 'Website A']);
    $this->assertDatabaseMissing('organisation_website_settings', ['organisation_id' => $organisationB->getKey(), 'brand_name' => 'Website A']);
});

it('keeps customer feedback tenant scoped, draft by default and immutable after publication', function (): void {
    [$owner, $organisation] = activeWebsiteOrganisation('Feedback Provider', 'feedback-provider');
    $host = 'feedback-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $host, 'organisation_id' => $organisation->getKey(), 'verification_token_hash' => hash('sha256', 'feedback'),
        'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($owner, 'web');
    $this->patchJson('/api/v1/organisations/'.$organisation->public_id.'/website', ['reviews' => [['author_label' => 'Customer A', 'body' => 'Careful and friendly service.', 'source_label' => 'Verified customer feedback', 'status' => 'draft']]])
        ->assertOk()->assertJsonPath('data.reviews.0.status', 'draft');
    $review = DB::table('organisation_website_reviews')->where('organisation_id', $organisation->getKey())->first();
    $this->patchJson('/api/v1/organisations/'.$organisation->public_id.'/website', ['reviews' => [['id' => $review->public_id, 'author_label' => 'Customer A', 'body' => 'Careful and friendly service.', 'source_label' => 'Verified customer feedback', 'status' => 'published']]])->assertOk();
    $this->getJson('/api/v1/public/websites/resolve?hostname='.$host)->assertOk()->assertJsonPath('data.reviews.0.name', 'Customer A');
    $this->patchJson('/api/v1/organisations/'.$organisation->public_id.'/website', ['reviews' => [['id' => $review->public_id, 'author_label' => 'Customer A', 'body' => 'Changed published copy.', 'source_label' => 'Verified customer feedback', 'status' => 'published']]])->assertUnprocessable();
});

it('normalizes and stores uploaded website photos privately and serves only approved tenant media', function (): void {
    [$owner, $organisation] = activeWebsiteOrganisation('Media Test', 'media-test');
    Storage::fake('website');
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'brand_name' => $organisation->name,
        'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    $hostname = 'media-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(),
        'verification_token_hash' => hash('sha256', 'proof'), 'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($owner, 'web');
    $upload = $this->post('/api/v1/organisations/'.$organisation->public_id.'/website/media', [
        'kind' => 'fleet', 'title' => 'Medium van', 'alt_text' => 'A medium moving van', 'image' => UploadedFile::fake()->image('van.png', 120, 80),
    ])->assertCreated()->assertJsonPath('data.status', 'quarantined');
    $mediaId = $upload->json('data.id');
    (new ScanStoredMedia('website_media', $mediaId))->handle(app(MalwareScanner::class));
    $row = DB::table('organisation_website_media')->where('public_id', $mediaId)->first();
    expect($row->mime_type)->toBe('image/webp')->and($row->width_px)->toBe(120)->and($row->height_px)->toBe(80);
    Storage::disk('website')->assertExists($row->storage_key);
    $this->get('/api/v1/public/websites/'.$hostname.'/media/'.$mediaId)->assertNotFound();
    $this->postJson('/api/v1/organisations/'.$organisation->public_id.'/website/media/'.$mediaId.'/approve', [])->assertOk();
    $this->get('/api/v1/public/websites/'.$hostname.'/media/'.$mediaId)->assertOk()->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->deleteJson('/api/v1/organisations/'.$organisation->public_id.'/website/media/'.$mediaId)->assertConflict();
    $replacement = $this->post('/api/v1/organisations/'.$organisation->public_id.'/website/media', [
        'kind' => 'fleet', 'title' => 'Medium van', 'alt_text' => 'Replacement medium moving van', 'image' => UploadedFile::fake()->image('replacement.png', 120, 80),
    ])->assertCreated();
    $replacementId = $replacement->json('data.id');
    (new ScanStoredMedia('website_media', $replacementId))->handle(app(MalwareScanner::class));
    $this->postJson('/api/v1/organisations/'.$organisation->public_id.'/website/media/'.$replacementId.'/approve', [])->assertOk();
    $this->deleteJson('/api/v1/organisations/'.$organisation->public_id.'/website/media/'.$mediaId)->assertNoContent();
    $this->get('/api/v1/public/websites/'.$hostname.'/media/'.$replacementId)->assertOk();
    [, $otherOrganisation] = activeWebsiteOrganisation('Other media tenant', 'other-media-tenant');
    $otherHost = 'other-'.Str::lower(Str::random(8)).'.test';
    DB::table('organisation_website_settings')->insert(['organisation_id' => $otherOrganisation->getKey(), 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('organisation_website_domains')->insert(['hostname' => $otherHost, 'organisation_id' => $otherOrganisation->getKey(), 'verification_token_hash' => hash('sha256', 'other'),
        'verified_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->get('/api/v1/public/websites/'.$otherHost.'/media/'.$mediaId)->assertNotFound();
});

it('rejects non-image and malformed hostname inputs', function (): void {
    [$owner, $organisation] = activeWebsiteOrganisation('Validation Website', 'validation-website');
    $this->actingAs($owner, 'web');
    $this->postJson('/api/v1/organisations/'.$organisation->public_id.'/website/domains', ['hostname' => 'https://evil.example'])->assertUnprocessable();
    $this->post('/api/v1/organisations/'.$organisation->public_id.'/website/media', [
        'kind' => 'service', 'title' => 'Bad upload', 'alt_text' => 'Not an image', 'image' => UploadedFile::fake()->create('not-image.jpg', 2, 'image/jpeg'),
    ])->assertUnprocessable();
});

it('keeps website publication and media scanning locked in production', function (): void {
    [$owner, $organisation] = activeWebsiteOrganisation('Locked Production Website', 'locked-production-website');
    $this->app['env'] = 'production';
    config(['websites.production_publication_enabled' => false, 'websites.production_media_enabled' => false]);
    $this->actingAs($owner, 'web');
    $token = str_repeat('a', 40);
    $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', $token);

    $this->patchJson('/api/v1/organisations/'.$organisation->public_id.'/website', ['status' => 'published'])->assertStatus(503);
    $this->post('/api/v1/organisations/'.$organisation->public_id.'/website/media', [
        'kind' => 'hero', 'title' => 'Hero', 'alt_text' => 'A moving van', 'image' => UploadedFile::fake()->image('hero.png', 120, 80),
    ])->assertUnprocessable();
    $this->getJson('/api/v1/public/websites/resolve?hostname=locked.example.test')->assertNotFound();
});

it('requires verified tenant domains, approved content, contact details and clean approved media for production publication', function (): void {
    [$owner, $organisation] = activeWebsiteOrganisation('Publication Requirements', 'publication-requirements');
    DB::table('organisations')->where('id', $organisation->getKey())->update(['contact_email' => 'moves@example.test']);
    DB::table('organisation_website_settings')->insert(['organisation_id' => $organisation->getKey(), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
    $this->app['env'] = 'production';
    config(['websites.production_publication_enabled' => true, 'websites.platform_domain' => '']);
    $this->actingAs($owner, 'web');
    $token = str_repeat('b', 40);
    $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', $token);

    $content = ['status' => 'published', 'privacy_content' => 'Approved privacy information.',
        'terms_content' => 'Approved terms.', 'cancellation_content' => 'Approved cancellation information.'];
    $this->patchJson('/api/v1/organisations/'.$organisation->public_id.'/website', $content)->assertUnprocessable();
    $hostname = 'publication-'.Str::lower(Str::random(8)).'.example.test';
    DB::table('organisation_website_domains')->insert(['hostname' => $hostname, 'organisation_id' => $organisation->getKey(),
        'verification_token_hash' => hash('sha256', 'published-proof'), 'verified_at' => now(), 'is_active' => true,
        'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);

    $this->patchJson('/api/v1/organisations/'.$organisation->public_id.'/website', $content)->assertOk()
        ->assertJsonPath('data.status', 'published');
    $this->patchJson('/api/v1/organisations/'.$organisation->public_id.'/website', ['privacy_content' => null])->assertUnprocessable();
    $this->assertDatabaseHas('organisation_website_settings', ['organisation_id' => $organisation->getKey(), 'status' => 'published', 'privacy_content' => 'Approved privacy information.']);
    DB::table('organisation_website_media')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $organisation->getKey(),
        'kind' => 'hero', 'title' => 'Unsafe hero image', 'alt_text' => 'An unscanned image', 'storage_key' => 'quarantine/test.upload',
        'mime_type' => 'image/webp', 'width_px' => 100, 'height_px' => 100, 'size_bytes' => 10,
        'status' => 'approved', 'scanner_status' => 'infected', 'uploaded_by_user_id' => $owner->getKey(), 'created_at' => now(), 'updated_at' => now()]);
    $this->patchJson('/api/v1/organisations/'.$organisation->public_id.'/website', ['status' => 'draft'])->assertOk();
    $this->patchJson('/api/v1/organisations/'.$organisation->public_id.'/website', $content)->assertUnprocessable();
});
