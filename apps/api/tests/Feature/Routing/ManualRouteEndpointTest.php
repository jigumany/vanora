<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Models\QuoteRequest;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\Phase04PermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, Phase04PermissionsSeeder::class]);
    $this->owner = User::factory()->create();
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner, [
        'name' => 'Route Operator', 'slug' => 'route-operator', 'type' => 'transport_company',
    ], null);
    $this->actingAs($this->owner, 'web');
    $this->prefix = '/api/v1/organisations/'.$this->organisation->public_id;
    $this->request = QuoteRequest::factory()->create([
        'provider_organisation_id' => $this->organisation->getKey(),
        'journey' => [
            'collection' => ['address_line_1' => '1 Private Road', 'postcode' => 'PR1 1AA', 'longitude' => -2.703, 'latitude' => 53.763],
            'delivery' => ['address_line_1' => '2 Private Road', 'postcode' => 'PR2 2BB', 'longitude' => -2.8, 'latitude' => 53.7],
        ],
    ]);
});

it('records reasoned operator road measurements against a scoped request without returning private locations', function (): void {
    $response = $this->postJson($this->prefix.'/quote-requests/'.$this->request->public_id.'/routes/manual', [
        'route_kind' => 'loaded_journey', 'distance_metres' => 15000, 'duration_seconds' => 1800,
        'reason' => 'Verified using the carrier route planning system.',
    ])->assertCreated()->assertJsonPath('data.source', 'manual_operator')
        ->assertJsonPath('data.distance_metres', 15000)->assertJsonPath('data.duration_seconds', 1800)
        ->assertJsonMissingPath('data.origin')->assertJsonMissingPath('data.destination');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
    $this->assertDatabaseHas('quote_route_snapshots', [
        'provider_organisation_id' => $this->organisation->getKey(), 'quote_request_id' => $this->request->getKey(),
        'route_kind' => 'loaded_journey', 'source' => 'manual_operator', 'status' => 'manual_verified',
        'distance_metres' => 15000, 'duration_seconds' => 1800,
    ]);
    expect(fn () => DB::transaction(fn () => DB::table('quote_route_snapshots')->where('public_id', $response->json('data.id'))->update(['distance_metres' => 1])))
        ->toThrow(QueryException::class);
    $audit = DB::table('audit_events')->where('action', 'quote.route.manually_recorded')->firstOrFail();
    expect($audit->reason)->toBe('Verified using the carrier route planning system.')
        ->and($audit->after)->not->toContain('Private Road')->and($audit->metadata)->not->toContain('Private Road');
});

it('rejects invalid route measurements and journey coordinates before writing snapshots', function (): void {
    $url = $this->prefix.'/quote-requests/'.$this->request->public_id.'/routes/manual';
    $this->postJson($url, ['route_kind' => 'loaded_journey', 'distance_metres' => 0, 'duration_seconds' => 20, 'reason' => 'Checked manually by dispatch.'])->assertUnprocessable();
    $this->request->update(['journey' => ['collection' => ['longitude' => 181, 'latitude' => 20], 'delivery' => ['longitude' => -2.8, 'latitude' => 53.7]]]);
    $this->postJson($url, ['route_kind' => 'loaded_journey', 'distance_metres' => 100, 'duration_seconds' => 20, 'reason' => 'Checked manually by dispatch.'])->assertUnprocessable();
    expect(DB::table('quote_route_snapshots')->count())->toBe(0);
});

it('records a postcode based manual route when customer coordinates are unavailable', function (): void {
    $this->request->update(['journey' => [
        'collection' => ['postcode' => 'PR1 1AA', 'address_line_1' => '1 Private Road'],
        'delivery' => ['postcode' => 'PR2 2BB', 'address_line_1' => '2 Private Road'],
    ]]);

    $this->postJson($this->prefix.'/quote-requests/'.$this->request->public_id.'/routes/manual', [
        'route_kind' => 'loaded_journey', 'distance_metres' => 12000, 'duration_seconds' => 1500,
        'reason' => 'Checked against an operator road route.',
    ])->assertCreated()->assertJsonPath('data.status', 'manual_verified');
});

it('does not resolve a foreign tenant request through the manual route endpoint', function (): void {
    $otherOwner = User::factory()->create();
    $otherOrganisation = app(RegisterOrganisation::class)->handle($otherOwner, [
        'name' => 'Other Route Operator', 'slug' => 'other-route-operator', 'type' => 'transport_company',
    ], null);
    $foreign = QuoteRequest::factory()->create(['provider_organisation_id' => $otherOrganisation->getKey()]);

    $this->postJson($this->prefix.'/quote-requests/'.$foreign->public_id.'/routes/manual', [
        'route_kind' => 'loaded_journey', 'distance_metres' => 100, 'duration_seconds' => 20,
        'reason' => 'Checked manually by dispatch.',
    ])->assertNotFound();
    expect(DB::table('quote_route_snapshots')->count())->toBe(0);
});
