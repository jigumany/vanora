<?php

use App\Console\Commands\CleanupIntelligenceImages;
use App\Console\Commands\RecoverStaleInventoryAnalyses;
use App\Domains\Intelligence\Actions\PersistInventorySuggestions;
use App\Domains\Intelligence\Actions\StartInventoryAnalysis;
use App\Domains\Intelligence\Contracts\InventoryVisionProvider;
use App\Domains\Intelligence\DTOs\InventoryVisionRequest;
use App\Domains\Intelligence\Jobs\AnalyseInventoryRequest;
use App\Domains\Intelligence\Jobs\PrepareQuoteRequestImage;
use App\Domains\Intelligence\Providers\FakeInventoryVisionProvider;
use App\Domains\Intelligence\Providers\InventoryVisionFailure;
use App\Domains\Intelligence\Providers\OpenAiInventoryVisionProvider;
use App\Domains\Intelligence\Services\InventoryRecognitionSchema;
use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Domains\Security\Jobs\ScanStoredMedia;
use App\Domains\Security\MalwareScanner;
use App\Models\InventoryAnalysisRequest;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\OrganisationService;
use App\Models\QuoteRequest;
use App\Models\QuoteRequestImage;
use App\Models\TransportService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(AccessControlSeeder::class);
    Queue::fake();
    Storage::fake('intelligence');
    config(['intelligence.provider' => 'fake', 'intelligence.fake_scenario' => 'success']);
    $this->providerUser = User::factory()->create(['email_verified_at' => now()]);
    $this->provider = app(RegisterOrganisation::class)->handle($this->providerUser,
        ['name' => 'Recognition provider', 'slug' => 'recognition-provider', 'type' => 'transport_company'], null);
    $this->provider->forceFill(['status' => 'active', 'verification_status' => 'approved'])->save();
    $this->service = TransportService::factory()->create();
    (new OrganisationService)->forceFill(['organisation_id' => $this->provider->getKey(),
        'transport_service_id' => $this->service->getKey(), 'is_enabled' => true, 'minimum_crew_size' => 1])->save();
    $this->customer = User::factory()->create(['email' => 'vision-customer@example.test', 'email_verified_at' => now()]);
    $payload = ['provider_organisation_id' => $this->provider->public_id, 'channel' => 'direct',
        'contact_name' => 'Vision Customer', 'contact_email' => $this->customer->email,
        'transport_service_id' => $this->service->public_id,
        'journey' => ['collection' => ['postcode' => 'PR1 2AR'], 'delivery' => ['postcode' => 'PR2 3AB']],
        'collection_access' => ['property_type' => 'house', 'floor_level' => 0, 'stairs' => false, 'lift_available' => false,
            'lift_suitable' => null, 'parking_available' => true, 'walking_distance_metres' => 0],
        'delivery_access' => ['property_type' => 'house', 'floor_level' => 0, 'stairs' => false, 'lift_available' => false,
            'lift_suitable' => null, 'parking_available' => true, 'walking_distance_metres' => 0], 'items' => []];
    $response = $this->actingAs($this->customer, 'web')->postJson('/api/v1/quote-requests', $payload)->assertCreated();
    $this->requestId = $response->json('data.id');
    $this->request = QuoteRequest::query()->where('public_id', $this->requestId)->firstOrFail();
});

it('accepts a photo-only request and privately stores, prepares, analyzes, and confirms a reviewed item', function (): void {
    expect($this->request->items()->count())->toBe(0);
    $category = InventoryCategory::query()->create(['code' => 'recognition-furniture', 'name' => 'Furniture']);
    $catalogueSofa = InventoryItem::query()->create(['category_id' => $category->getKey(), 'code' => 'recognition-sofa',
        'name' => 'Sofa', 'length_mm' => 2100, 'width_mm' => 900, 'height_mm' => 850, 'weight_grams' => 70000]);
    $photo = UploadedFile::fake()->image('living-room.png', 640, 480);
    $upload = $this->actingAs($this->customer, 'web')->post('/api/v1/quote-requests/'.$this->requestId.'/images', ['image' => $photo])->assertCreated();
    $imageId = $upload->json('data.id');
    expect($upload->json('data.processing_status'))->toBe('pending');
    $image = $this->request->images()->where('public_id', $imageId)->firstOrFail();
    expect($image->disk)->toBe('intelligence')->and($image->original_storage_key)->not->toContain('living-room');
    expect(config('filesystems.disks.intelligence.visibility'))->toBe('private');

    (new ScanStoredMedia('quote_image', $imageId))->handle(app(MalwareScanner::class));
    (new PrepareQuoteRequestImage($imageId))->handle();
    $this->actingAs($this->customer, 'web')->getJson('/api/v1/quote-requests/'.$this->requestId.'/images')->assertOk()
        ->assertJsonPath('data.0.processing_status', 'ready');
    $this->actingAs($this->customer, 'web')->withHeader('Origin', 'http://localhost:3000')
        ->get('/api/v1/quote-requests/'.$this->requestId.'/images/'.$imageId.'/preview')->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Access-Control-Expose-Headers', 'X-Request-Id, X-Content-Type-Options');

    $started = $this->actingAs($this->customer, 'web')->withHeader('Idempotency-Key', 'vision-test-1')
        ->postJson('/api/v1/quote-requests/'.$this->requestId.'/inventory-analyses', [])->assertStatus(202);
    $analysisId = $started->json('data.id');
    $this->actingAs($this->customer, 'web')->withHeader('Idempotency-Key', 'vision-test-1')
        ->postJson('/api/v1/quote-requests/'.$this->requestId.'/inventory-analyses', [])->assertStatus(202)
        ->assertJsonPath('data.id', $analysisId);
    $analysis = InventoryAnalysisRequest::query()->where('public_id', $analysisId)->firstOrFail();
    (new AnalyseInventoryRequest($analysisId))->handle(new FakeInventoryVisionProvider, app(PersistInventorySuggestions::class));
    $analysis->refresh();
    expect($analysis->status)->toBe('requires_review')->and($analysis->input_tokens)->toBe(100)
        ->and($analysis->suggestions()->count())->toBe(1);
    $suggestion = $analysis->suggestions()->firstOrFail();
    $this->actingAs($this->customer, 'web')->patchJson('/api/v1/quote-requests/'.$this->requestId.'/inventory-analyses/'.$analysisId.'/suggestions/'.$suggestion->public_id,
        ['label' => 'Sofa', 'quantity' => 1, 'catalogue_item_id' => $catalogueSofa->public_id,
            'include' => true, 'customer_measurements' => ['length_mm' => 2100]])->assertOk();
    $this->actingAs($this->customer, 'web')->postJson('/api/v1/quote-requests/'.$this->requestId.'/inventory-analyses/'.$analysisId.'/confirm', [])
        ->assertOk()->assertJsonPath('data.inventory_confirmed', true);
    expect($this->request->fresh()->inventory_confirmed)->toBeTrue()
        ->and($this->request->items()->sole()->measurement_source)->toBe('customer_reported')
        ->and($this->request->items()->sole()->inventory_item_id)->toBe($catalogueSofa->getKey())
        ->and($this->request->items()->sole()->length_mm)->toBe(2100)
        ->and($this->request->items()->sole()->width_mm)->toBeNull()
        ->and($this->request->items()->sole()->snapshot['measurement_provenance']['width_mm'])->toBe('unknown')
        ->and(DB::table('quotations')->where('quote_request_id', $this->request->getKey())->exists())->toBeFalse();
    $this->request->forceFill(['inventory_confirmed' => false])->save();
    $this->actingAs($this->customer, 'web')->postJson('/api/v1/quote-requests/'.$this->requestId.'/inventory-analyses/'.$analysisId.'/confirm', [])
        ->assertOk();
    expect($this->request->items()->count())->toBe(1);
});

it('rejects reusing an idempotency key for a changed photograph set', function (): void {
    foreach (['first.png', 'second.png'] as $filename) {
        $dimension = $filename === 'first.png' ? 32 : 33;
        $response = $this->actingAs($this->customer, 'web')->post('/api/v1/quote-requests/'.$this->requestId.'/images',
            ['image' => UploadedFile::fake()->image($filename, $dimension, 32)])->assertCreated();
        (new ScanStoredMedia('quote_image', $response->json('data.id')))->handle(app(MalwareScanner::class));
        (new PrepareQuoteRequestImage($response->json('data.id')))->handle();
        if ($filename === 'first.png') {
            $this->actingAs($this->customer, 'web')->withHeader('Idempotency-Key', 'same-key')
                ->postJson('/api/v1/quote-requests/'.$this->requestId.'/inventory-analyses', [])->assertStatus(202);
        }
    }
    $this->actingAs($this->customer, 'web')->withHeader('Idempotency-Key', 'same-key')
        ->postJson('/api/v1/quote-requests/'.$this->requestId.'/inventory-analyses', [])
        ->assertUnprocessable()->assertJsonValidationErrors('Idempotency-Key');
});

it('opens a bounded provider circuit after repeated retryable failures and skips provider calls while open', function (): void {
    Cache::flush();
    config(['intelligence.fake_scenario' => 'timeout', 'intelligence.max_attempts' => 3,
        'intelligence.circuit_failure_threshold' => 1, 'intelligence.circuit_open_seconds' => 60]);
    $upload = $this->actingAs($this->customer, 'web')->post('/api/v1/quote-requests/'.$this->requestId.'/images',
        ['image' => UploadedFile::fake()->image('circuit.jpg', 32, 32)])->assertCreated();
    (new ScanStoredMedia('quote_image', $upload->json('data.id')))->handle(app(MalwareScanner::class));
    (new PrepareQuoteRequestImage($upload->json('data.id')))->handle();
    $started = $this->actingAs($this->customer, 'web')->withHeader('Idempotency-Key', 'circuit-analysis')
        ->postJson('/api/v1/quote-requests/'.$this->requestId.'/inventory-analyses', [])->assertStatus(202);
    $analysisId = $started->json('data.id');
    $job = new AnalyseInventoryRequest($analysisId);
    try {
        $job->handle(new FakeInventoryVisionProvider, app(PersistInventorySuggestions::class));
        test()->fail('Expected the first provider timeout to be retryable.');
    } catch (InventoryVisionFailure $failure) {
        expect($failure->classification)->toBe('provider_timeout');
    }
    $job->handle(new FakeInventoryVisionProvider, app(PersistInventorySuggestions::class));
    $analysis = InventoryAnalysisRequest::query()->where('public_id', $analysisId)->firstOrFail();
    expect($analysis->status)->toBe('queued')->and($analysis->error_classification)->toBe('provider_circuit_open');
});

it('deduplicates byte-identical uploads and prevents another customer from listing private photos', function (): void {
    $this->actingAs($this->customer, 'web')->getJson('/api/v1/quote-requests/'.$this->requestId)->assertOk()
        ->assertJsonPath('data.inventory_confirmed', false);
    $photo = UploadedFile::fake()->image('same.png', 320, 240);
    $first = $this->actingAs($this->customer, 'web')->post('/api/v1/quote-requests/'.$this->requestId.'/images', ['image' => $photo])->assertCreated();
    $second = $this->actingAs($this->customer, 'web')->post('/api/v1/quote-requests/'.$this->requestId.'/images', ['image' => $photo])->assertOk();
    expect($second->json('data.id'))->toBe($first->json('data.id'))->and($this->request->images()->count())->toBe(1);
    $other = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($other, 'web')->getJson('/api/v1/quote-requests/'.$this->requestId)->assertNotFound();
    $this->actingAs($other, 'web')->getJson('/api/v1/quote-requests/'.$this->requestId.'/images')->assertNotFound();
});

it('accepts a verified guest credential only for its own request and keeps it out of image metadata', function (): void {
    $credential = bin2hex(random_bytes(32));
    $this->request->forceFill(['customer_user_id' => null, 'guest_credential_hash' => hash('sha256', $credential), 'guest_expires_at' => now()->addDays(2)])->save();
    $response = $this->withHeader('Authorization', 'Bearer '.$credential)
        ->post('/api/v1/guest/quote-requests/'.$this->requestId.'/images', ['image' => UploadedFile::fake()->image('guest.jpg', 40, 40)])
        ->assertCreated();
    expect($response->json())->not->toContain($credential)
        ->and($this->withHeader('Authorization', 'Bearer '.bin2hex(random_bytes(32)))
            ->getJson('/api/v1/guest/quote-requests/'.$this->requestId.'/images')->status())->toBe(404);
});

it('scopes provider image reads to the active organisation and quote request', function (): void {
    $photo = UploadedFile::fake()->image('tenant-private.png', 32, 32);
    $this->actingAs($this->customer, 'web')->post('/api/v1/quote-requests/'.$this->requestId.'/images', ['image' => $photo])->assertCreated();
    $otherUser = User::factory()->create(['email_verified_at' => now()]);
    $otherOrganisation = app(RegisterOrganisation::class)->handle($otherUser,
        ['name' => 'Different tenant', 'slug' => 'different-tenant', 'type' => 'transport_company'], null);
    $otherOrganisation->forceFill(['status' => 'active', 'verification_status' => 'approved'])->save();
    $this->actingAs($otherUser, 'web')->getJson('/api/v1/organisations/'.$otherOrganisation->public_id
        .'/quote-requests/'.$this->requestId.'/images')->assertNotFound();
});

it('keeps platform intelligence metrics and alias administration behind MFA authorization and permission checks', function (): void {
    $this->getJson('/api/v1/platform/intelligence/summary')->assertForbidden();
    $this->actingAs($this->customer, 'web')->getJson('/api/v1/platform/intelligence/summary')->assertForbidden();
    $this->actingAs($this->customer, 'web')->postJson('/api/v1/platform/intelligence/catalogue-aliases', [
        'inventory_item_id' => '01JGF2E8N7S5ZMM8BGXW9PWBXS', 'alias' => 'Couch',
    ])->assertForbidden();
});

it('blocks fake provider use and unscanned images in production while preserving manual entry', function (): void {
    config(['intelligence.provider' => 'fake']);
    $this->app->detectEnvironment(fn (): string => 'production');
    try {
        expect(fn () => app(InventoryVisionProvider::class))->toThrow(LogicException::class);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
    $upload = $this->actingAs($this->customer, 'web')->post('/api/v1/quote-requests/'.$this->requestId.'/images',
        ['image' => UploadedFile::fake()->image('quarantined.jpg', 32, 32)])->assertCreated();
    (new PrepareQuoteRequestImage($upload->json('data.id')))->handle();
    $this->app->detectEnvironment(fn (): string => 'production');
    try {
        expect(fn () => app(StartInventoryAnalysis::class)->handle($this->request, 'prod-unscanned-image'))
            ->toThrow(ValidationException::class);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
    expect($this->request->items()->count())->toBe(0);
});

it('rejects decoder-mismatched files and validates provider image references independently', function (): void {
    $text = UploadedFile::fake()->createWithContent('picture.png', 'not an image');
    $this->actingAs($this->customer, 'web')->post('/api/v1/quote-requests/'.$this->requestId.'/images', ['image' => $text])
        ->assertUnprocessable()->assertJsonValidationErrors('image');

    $id = '01JGF2E8N7S5ZMM8BGXW9PWBXS';
    $result = (new FakeInventoryVisionProvider)->analyse(new InventoryVisionRequest('test-analysis',
        [['id' => $id, 'mime_type' => 'image/jpeg', 'bytes' => 'jpeg']], '', 'test'));
    expect(InventoryRecognitionSchema::validate($result->payload, [$id]))->toHaveKey('items');
    $invalidPayload = $result->payload;
    $invalidPayload['items'][0]['source_image_ids'] = ['01JGF2E8N7S5ZMM8BGXW9PWBXT'];
    expect(fn () => InventoryRecognitionSchema::validate($invalidPayload, [$id]))
        ->toThrow(ValidationException::class);
});

it('sends only prepared image content to the configured Responses endpoint and maps provider throttling safely', function (): void {
    $imageId = '01JGF2E8N7S5ZMM8BGXW9PWBXS';
    config(['intelligence.api_key' => 'test-only-key', 'intelligence.model' => 'vision-fixture',
        'intelligence.endpoint' => 'https://fixture.example/v1/responses']);
    $payload = ['schema_version' => '1', 'items' => [], 'unrecognised_items' => [], 'possible_duplicates' => [],
        'image_quality_issues' => [], 'requires_manual_review' => false];
    Http::fake(['fixture.example/v1/responses' => Http::sequence()->push(['id' => 'resp_fixture', 'status' => 'completed',
        'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($payload, JSON_THROW_ON_ERROR)]]]],
        'usage' => ['input_tokens' => 25, 'output_tokens' => 12]], 200)->pushStatus(429)]);
    $result = (new OpenAiInventoryVisionProvider)->analyse(new InventoryVisionRequest('analysis-fixture',
        [['id' => $imageId, 'mime_type' => 'image/jpeg', 'bytes' => 'prepared-jpeg']], 'vision-fixture', 'prompt-v1'));
    expect($result->providerRequestReference)->toBe('resp_fixture')->and($result->inputTokens)->toBe(25);
    Http::assertSent(fn ($request): bool => $request->url() === 'https://fixture.example/v1/responses'
        && $request['store'] === false && $request['model'] === 'vision-fixture'
        && str_contains(json_encode($request['input'], JSON_THROW_ON_ERROR), base64_encode('prepared-jpeg')));

    expect(fn () => (new OpenAiInventoryVisionProvider)->analyse(new InventoryVisionRequest('analysis-throttled',
        [['id' => $imageId, 'mime_type' => 'image/jpeg', 'bytes' => 'prepared-jpeg']], 'vision-fixture', 'prompt-v1')))
        ->toThrow(InventoryVisionFailure::class);
});

it('cleans expired private image derivatives, recognition results, and usage by configured retention', function (): void {
    config(['intelligence.result_retention_days' => 1]);
    $original = 'quarantine/'.$this->request->provider_organisation_id.'/'.$this->request->public_id.'/original.upload';
    $prepared = 'prepared/'.$this->request->provider_organisation_id.'/'.$this->request->public_id.'/image.jpg';
    $thumbnail = 'thumbnails/'.$this->request->provider_organisation_id.'/'.$this->request->public_id.'/image.jpg';
    Storage::disk('intelligence')->put($original, 'synthetic-original');
    Storage::disk('intelligence')->put($prepared, 'synthetic-prepared');
    Storage::disk('intelligence')->put($thumbnail, 'synthetic-thumbnail');
    $image = QuoteRequestImage::query()->create([
        'provider_organisation_id' => $this->request->provider_organisation_id, 'quote_request_id' => $this->request->getKey(),
        'uploaded_by_user_id' => $this->customer->getKey(), 'disk' => 'intelligence', 'original_storage_key' => $original,
        'prepared_storage_key' => $prepared, 'thumbnail_storage_key' => $thumbnail, 'original_filename' => 'private.png',
        'mime_type' => 'image/png', 'file_size_bytes' => 100, 'width_px' => 32, 'height_px' => 32,
        'content_sha256' => hash('sha256', 'retention-image'), 'processing_status' => 'ready', 'security_status' => 'safe_reencoded',
        'original_retention_expires_at' => now()->subDay(), 'prepared_retention_expires_at' => now()->subDay(),
    ]);
    $analysis = InventoryAnalysisRequest::query()->create([
        'provider_organisation_id' => $this->request->provider_organisation_id, 'quote_request_id' => $this->request->getKey(),
        'idempotency_key_hash' => hash('sha256', 'retention-key'), 'input_fingerprint' => hash('sha256', 'retention-input'),
        'provider' => 'fake', 'model_identifier' => 'fixture', 'prompt_version' => 'test', 'schema_version' => '1',
        'status' => 'completed', 'completed_at' => now()->subDays(2),
    ]);
    DB::table('inventory_analysis_usage')->insert([
        'provider_organisation_id' => $this->request->provider_organisation_id, 'analysis_request_id' => $analysis->getKey(),
        'provider' => 'fake', 'model_identifier' => 'fixture', 'image_count' => 1, 'outcome' => 'completed',
        'recorded_at' => now()->subDays(2),
    ]);

    expect(Artisan::call('intelligence:cleanup-images'))->toBe(CleanupIntelligenceImages::SUCCESS)
        ->and(QuoteRequestImage::query()->whereKey($image->getKey())->exists())->toBeFalse()
        ->and(InventoryAnalysisRequest::query()->whereKey($analysis->getKey())->exists())->toBeFalse()
        ->and(DB::table('inventory_analysis_usage')->where('analysis_request_id', $analysis->getKey())->exists())->toBeFalse();
    Storage::disk('intelligence')->assertMissing($original);
    Storage::disk('intelligence')->assertMissing($prepared);
    Storage::disk('intelligence')->assertMissing($thumbnail);
});

it('fails stale analyses safely, records their usage outcome, and recovers stuck image preparation', function (): void {
    $image = QuoteRequestImage::query()->create([
        'provider_organisation_id' => $this->request->provider_organisation_id, 'quote_request_id' => $this->request->getKey(),
        'uploaded_by_user_id' => $this->customer->getKey(), 'disk' => 'intelligence',
        'original_storage_key' => 'quarantine/stale.upload', 'mime_type' => 'image/png', 'file_size_bytes' => 100,
        'width_px' => 32, 'height_px' => 32, 'content_sha256' => hash('sha256', 'stale-image'),
        'processing_status' => 'preparing', 'security_status' => 'quarantined',
    ]);
    $analysis = InventoryAnalysisRequest::query()->create([
        'provider_organisation_id' => $this->request->provider_organisation_id, 'quote_request_id' => $this->request->getKey(),
        'idempotency_key_hash' => hash('sha256', 'stale-key'), 'input_fingerprint' => hash('sha256', 'stale-input'),
        'provider' => 'fake', 'model_identifier' => 'fixture', 'prompt_version' => 'test', 'schema_version' => '1',
        'status' => 'processing', 'estimated_cost_microusd' => 25_000,
    ]);
    DB::table('inventory_analysis_images')->insert([
        'provider_organisation_id' => $this->request->provider_organisation_id, 'quote_request_id' => $this->request->getKey(),
        'analysis_request_id' => $analysis->getKey(), 'quote_request_image_id' => $image->getKey(),
    ]);
    DB::table('inventory_analysis_requests')->where('id', $analysis->getKey())->update(['updated_at' => now()->subHours(3)]);
    DB::table('quote_request_images')->where('id', $image->getKey())->update(['updated_at' => now()->subMinutes(40)]);

    expect(Artisan::call('intelligence:recover-stale'))->toBe(RecoverStaleInventoryAnalyses::SUCCESS)
        ->and($analysis->fresh()->status)->toBe('failed')
        ->and($analysis->fresh()->error_classification)->toBe('worker_interrupted')
        ->and($image->fresh()->processing_status)->toBe('failed')
        ->and($image->fresh()->rejection_reason)->toBe('worker_interrupted')
        ->and(DB::table('inventory_analysis_usage')->where('analysis_request_id', $analysis->getKey())->value('outcome'))->toBe('failed');
});
