<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Outbox\DeliverOutboxEvent;
use App\Mail\QuoteRequestAcknowledgementMail;
use App\Mail\QuoteRequestLeadMail;
use App\Mail\QuoteRequestVerificationMail;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\OrganisationService;
use App\Models\QuoteRequest;
use App\Models\TransportService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
    Mail::fake();
    $this->owner = User::factory()->create(['email_verified_at' => now()]);
    $this->provider = app(RegisterOrganisation::class)->handle($this->owner, ['name' => 'Request Provider', 'slug' => 'request-provider', 'type' => 'transport_company'], null);
    $this->provider->forceFill(['status' => 'active', 'verification_status' => 'approved'])->save();
    $this->service = TransportService::factory()->create();
    $this->organisationService = new OrganisationService;
    $this->organisationService->forceFill(['organisation_id' => $this->provider->getKey(), 'transport_service_id' => $this->service->getKey(), 'is_enabled' => true, 'minimum_crew_size' => 1])->save();
    $this->payload = [
        'provider_organisation_id' => $this->provider->public_id, 'channel' => 'direct', 'contact_name' => 'Guest Customer',
        'contact_email' => 'guest@example.test', 'contact_phone' => '+44123456789', 'transport_service_id' => $this->service->public_id,
        'journey' => ['collection' => ['postcode' => 'PR1 2AR'], 'delivery' => ['postcode' => 'PR2 3AB']],
        'preferred_date' => now()->addDays(5)->toDateString(), 'preferred_time_window' => '09:00-12:00',
        'collection_access' => ['property_type' => 'house', 'floor_level' => 0, 'stairs' => false, 'lift_available' => false, 'lift_suitable' => null, 'parking_available' => true, 'walking_distance_metres' => 0],
        'delivery_access' => ['property_type' => 'flat', 'floor_level' => 1, 'stairs' => true, 'lift_available' => true, 'lift_suitable' => true, 'parking_available' => true, 'walking_distance_metres' => 10],
        'items' => [['source' => 'customer', 'name' => 'Custom desk', 'quantity' => 2, 'length_mm' => 1200, 'width_mm' => 600, 'height_mm' => 750, 'weight_grams' => 25000, 'fragile' => false]],
    ];
});

it('creates a direct guest request without email verification and snapshots customer measurements', function (): void {
    $response = $this->postJson('/api/v1/quote-requests', $this->payload)->assertCreated();
    $requestId = $response->json('data.id');
    $credential = $response->json('guest_access_credential');
    expect(strlen($credential))->toBe(64)->and($response->json('data.items.0.id'))->toMatch('/^[0-9A-HJKMNP-TV-Z]{26}$/i');
    $request = QuoteRequest::query()->where('public_id', $requestId)->firstOrFail();
    expect($request->getRawOriginal('guest_credential_hash'))->toBe(hash('sha256', $credential))
        ->and($request->contact_verified_at)->toBeNull()
        ->and($request->items()->first()->snapshot_name)->toBe('Custom desk')
        ->and($request->items()->first()->weight_grams)->toBe(25000);
    expect($response->json())->not->toHaveKey('contact_verification_code_hash')
        ->and($request->contact_verification_code_hash)->toBeNull()
        ->and($request->contact_verification_expires_at)->toBeNull();
    Mail::assertNothingQueued();
});

it('sends provider-assisted guest access by email without returning its credential to the operator', function (): void {
    $payload = [...$this->payload, 'channel' => 'company_assisted', 'contact_email' => 'assisted@example.test'];
    $response = $this->actingAs($this->owner, 'web')->postJson('/api/v1/organisations/'.$this->provider->public_id.'/quote-requests', $payload)->assertCreated();
    expect($response->json())->not->toHaveKey('guest_access_credential');
    $request = QuoteRequest::query()->where('contact_email', 'assisted@example.test')->firstOrFail();
    expect($request->customer_user_id)->toBeNull()->and($request->contact_verified_at)->toBeNull();
    Mail::assertQueued(QuoteRequestVerificationMail::class, fn (QuoteRequestVerificationMail $mail): bool => is_string($mail->accessCredential) && strlen($mail->accessCredential) === 64);
    expect(DB::table('audit_events')->where('action', 'quote_request.created')->where('subject_id', $request->public_id)->exists())->toBeTrue();
});

it('links a matching authenticated customer when using the direct customer API', function (): void {
    $customer = User::factory()->create(['email' => 'guest@example.test', 'email_verified_at' => now()]);
    $response = $this->actingAs($customer, 'web')->postJson('/api/v1/quote-requests', $this->payload)->assertCreated();
    expect($response->json())->not->toHaveKey('guest_access_credential');
    $request = QuoteRequest::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    expect((int) $request->customer_user_id)->toBe((int) $customer->getKey())
        ->and($request->contact_verified_at)->not->toBeNull()
        ->and($request->getRawOriginal('guest_credential_hash'))->toBeNull();
    Mail::assertNothingQueued();
});

it('keeps a website-originated quote as a verified guest request even with an unrelated signed-in session', function (): void {
    $this->provider->forceFill(['contact_email' => 'provider-alerts@example.test'])->save();
    DB::table('organisation_website_settings')->insert(['organisation_id' => $this->provider->getKey(), 'brand_name' => 'Request Provider', 'contact_email' => 'notifications@example.test',
        'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    config(['websites.preview_hosts' => ['request-provider.localhost' => $this->provider->public_id]]);
    $other = app(RegisterOrganisation::class)->handle(User::factory()->create(), ['name' => 'Other Provider', 'slug' => 'other-request-provider', 'type' => 'transport_company'], null);
    $customer = User::factory()->create(['email_verified_at' => now()]);
    $payload = [...$this->payload, 'provider_organisation_id' => $other->public_id];

    $response = $this->actingAs($customer, 'web')->postJson('/api/v1/public/websites/request-provider.localhost/quote-requests', $payload)->assertCreated();
    $request = QuoteRequest::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    expect($request->customer_user_id)->toBeNull()->and($request->contact_verified_at)->toBeNull()
        ->and((int) $request->provider_organisation_id)->toBe((int) $this->provider->getKey())
        ->and($response->json('guest_access_credential'))->toBeString();
    $event = DB::table('outbox_events')->where('event_type', 'website.quote-request.created.v1')->where('aggregate_id', $request->public_id)->firstOrFail();
    expect($event->payload)->not->toContain($response->json('guest_access_credential'));
    DB::table('outbox_events')->where('id', $event->id)->update(['status' => 'processing', 'attempts' => 1]);
    app(DeliverOutboxEvent::class)->handle($event->id, 1);
    Mail::assertSent(QuoteRequestLeadMail::class, fn (QuoteRequestLeadMail $mail): bool => $mail->hasTo('provider-alerts@example.test')
        && $mail->details['reference'] === $request->public_id
        && $mail->details['items'][0]['name'] === 'Custom desk');

    $acknowledgement = DB::table('outbox_events')->where('event_type', 'website.quote-request.acknowledged.v1')
        ->where('aggregate_id', $request->public_id)->firstOrFail();
    expect($acknowledgement->payload)->not->toContain($response->json('guest_access_credential'));
    DB::table('outbox_events')->where('id', $acknowledgement->id)->update(['status' => 'processing', 'attempts' => 1]);
    app(DeliverOutboxEvent::class)->handle($acknowledgement->id, 1);
    Mail::assertSent(QuoteRequestAcknowledgementMail::class, fn (QuoteRequestAcknowledgementMail $mail): bool => $mail->hasTo('guest@example.test')
        && str_contains($mail->requestUrl, '#request_id='.$request->public_id)
        && str_contains($mail->requestUrl, $response->json('guest_access_credential')));
    $processedAcknowledgement = DB::table('outbox_events')->where('id', $acknowledgement->id)->firstOrFail();
    expect($processedAcknowledgement->status)->toBe('processed')
        ->and($processedAcknowledgement->payload)->not->toContain($response->json('guest_access_credential'));
});

it('rejects mismatched authenticated customer email and a transport service not enabled by that provider', function (): void {
    $customer = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($customer, 'web')->postJson('/api/v1/quote-requests', $this->payload)->assertUnprocessable()
        ->assertJsonValidationErrors('contact_email');
    $otherService = TransportService::factory()->create();
    $payload = [...$this->payload, 'transport_service_id' => $otherService->public_id];
    $this->postJson('/api/v1/quote-requests', $payload)->assertNotFound();
});

it('snapshots catalogue estimates separately from customer supplied measurements and flags restricted goods for review', function (): void {
    $category = InventoryCategory::query()->create(['code' => 'test-furniture', 'name' => 'Furniture']);
    $catalogue = InventoryItem::query()->create(['category_id' => $category->getKey(), 'code' => 'test-sofa', 'name' => 'Catalogue sofa',
        'length_mm' => 2100, 'width_mm' => 900, 'height_mm' => 850, 'weight_grams' => 70000, 'restricted_goods' => true]);
    $payload = [...$this->payload, 'items' => [[...$this->payload['items'][0], 'item_id' => $catalogue->public_id,
        'name' => 'Sofa', 'length_mm' => 2050, 'measurement_source' => 'customer_reported']]];
    $response = $this->postJson('/api/v1/quote-requests', $payload)->assertCreated();
    $item = QuoteRequest::query()->where('public_id', $response->json('data.id'))->firstOrFail()->items()->firstOrFail();
    expect($item->length_mm)->toBe(2050)
        ->and($item->measurement_source)->toBe('customer_reported')
        ->and($item->manual_review_required)->toBeTrue()
        ->and($item->snapshot['restricted_goods'])->toBeTrue();
});

it('rejects prohibited goods and incomplete structured access declarations', function (): void {
    $prohibited = [...$this->payload, 'items' => [[...$this->payload['items'][0], 'contains_prohibited_goods' => true]]];
    $this->postJson('/api/v1/quote-requests', $prohibited)->assertUnprocessable()->assertJsonValidationErrors('items.0.contains_prohibited_goods');
    $incomplete = [...$this->payload, 'collection_access' => ['property_type' => 'house']];
    $this->postJson('/api/v1/quote-requests', $incomplete)->assertUnprocessable()->assertJsonValidationErrors('collection_access.stairs');
});

it('allows customers to find active providers with enabled services by name', function (): void {
    $this->getJson('/api/v1/quote-providers?search=Request%20Provider')->assertOk()
        ->assertJsonPath('data.0.id', $this->provider->public_id)
        ->assertJsonPath('data.0.services.0.id', $this->service->public_id)
        ->assertJsonMissingPath('data.0.organisation_id');
});

it('allows local MVA previews to quote an active draft provider while retaining the production approval gate', function (): void {
    $this->provider->forceFill(['verification_status' => 'draft'])->save();

    config()->set('app.env', 'local');
    $this->getJson('/api/v1/quote-providers/'.$this->provider->public_id)->assertOk()
        ->assertJsonPath('data.id', $this->provider->public_id);
    $this->postJson('/api/v1/quote-requests', $this->payload)->assertCreated();

    config()->set('app.env', 'production');
    $this->getJson('/api/v1/quote-providers/'.$this->provider->public_id)->assertNotFound();
    $this->postJson('/api/v1/quote-requests', $this->payload)->assertNotFound();
});

it('rejects coordinates outside WGS84 bounds before creating a request', function (): void {
    $payload = $this->payload;
    $payload['journey']['collection']['longitude'] = 181;
    $payload['journey']['collection']['latitude'] = 53.7;
    $this->postJson('/api/v1/quote-requests', $payload)->assertUnprocessable()
        ->assertJsonValidationErrors('journey.collection.longitude');
});

it('excludes disabled catalogue categories and items from new quote requests', function (): void {
    $category = InventoryCategory::query()->create(['code' => 'disabled-room', 'name' => 'Disabled room']);
    $item = InventoryItem::query()->create(['category_id' => $category->getKey(), 'code' => 'disabled-chair', 'name' => 'Chair',
        'length_mm' => 500, 'width_mm' => 500, 'height_mm' => 900, 'weight_grams' => 7000]);
    $category->forceFill(['is_active' => false])->save();
    $payload = [...$this->payload, 'items' => [[...$this->payload['items'][0], 'item_id' => $item->public_id, 'name' => 'Chair']]];

    $this->postJson('/api/v1/quote-requests', $payload)->assertUnprocessable();
    expect(QuoteRequest::query()->where('contact_email', $this->payload['contact_email'])->exists())->toBeFalse();
});
