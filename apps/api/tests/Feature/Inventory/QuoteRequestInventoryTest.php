<?php

use App\Domains\Organisations\Actions\RegisterOrganisation;
use App\Models\QuoteRequest;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\Phase04PermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, Phase04PermissionsSeeder::class]);
    $this->owner = User::factory()->create(['email_verified_at' => now()]);
    $this->organisation = app(RegisterOrganisation::class)->handle($this->owner,
        ['name' => 'Inventory Operator', 'slug' => 'inventory-operator', 'type' => 'transport_company'], null);
    $this->actingAs($this->owner, 'web');
    $this->prefix = '/api/v1/organisations/'.$this->organisation->public_id;
    $this->request = QuoteRequest::factory()->create(['provider_organisation_id' => $this->organisation->getKey()]);
});

it('allows a provider to add measured inventory, confirm it, and requires reconfirmation after edits', function (): void {
    $create = $this->postJson($this->prefix.'/quote-requests/'.$this->request->public_id.'/items', [
        'source' => 'operator', 'name' => 'Measured wardrobe', 'quantity' => 1,
        'length_mm' => 1800, 'width_mm' => 700, 'height_mm' => 600, 'weight_grams' => 52000,
        'measurement_source' => 'operator_measured', 'stackable' => false,
    ])->assertCreated();
    $item = $create->json('data.id');
    expect($create->json('data.measurement_source'))->toBe('operator_measured');
    $this->postJson($this->prefix.'/quote-requests/'.$this->request->public_id.'/confirm-inventory')
        ->assertOk()->assertJsonPath('data.inventory_confirmed', true);
    $this->patchJson($this->prefix.'/quote-requests/'.$this->request->public_id.'/items/'.$item, ['quantity' => 2])
        ->assertOk()->assertJsonPath('data.quantity', 2);
    expect($this->request->fresh()->inventory_confirmed)->toBeFalse()
        ->and(DB::table('audit_events')->where('action', 'quote_request.inventory_item.added')->exists())->toBeTrue()
        ->and(DB::table('audit_events')->where('action', 'quote_request.inventory.confirmed')->exists())->toBeTrue();
});

it('does not resolve another provider request by public identifier', function (): void {
    $other = User::factory()->create();
    $organisation = app(RegisterOrganisation::class)->handle($other,
        ['name' => 'Other Inventory Operator', 'slug' => 'other-inventory-operator', 'type' => 'transport_company'], null);
    $foreign = QuoteRequest::factory()->create(['provider_organisation_id' => $organisation->getKey()]);
    $this->postJson($this->prefix.'/quote-requests/'.$foreign->public_id.'/items', [
        'source' => 'operator', 'name' => 'Foreign item', 'quantity' => 1,
    ])->assertNotFound();
});

it('presents public identifiers and omits internal tenant and credential fields', function (): void {
    $this->getJson($this->prefix.'/quote-requests/'.$this->request->public_id)
        ->assertOk()->assertJsonPath('data.public_id', $this->request->public_id)
        ->assertJsonPath('data.id', $this->request->public_id)
        ->assertJsonMissingPath('data.provider_organisation_id')
        ->assertJsonMissingPath('data.customer_user_id')
        ->assertJsonMissingPath('data.guest_credential_hash');
});
