<?php

use App\Mail\QuoteRequestVerificationMail;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

it('allows private guest retrieval before email verification and rejects expired or mismatched credentials', function (): void {
    $credential = 'x'.str_repeat('q', 63);
    $q = QuoteRequest::factory()->create(['guest_credential_hash' => hash('sha256', $credential), 'guest_expires_at' => now()->addDay()]);
    $this->withHeader('Authorization', 'Bearer '.$credential)->getJson('/api/v1/guest/quote-requests/'.$q->public_id)
        ->assertOk()->assertJsonPath('data.contact_verified', false);
    $this->withHeader('Authorization', 'Bearer '.$credential)->getJson('/api/v1/guest/quote-requests/'.$q->public_id.'/images')->assertOk();
    $q->forceFill(['contact_verified_at' => now()])->save();
    $this->withHeader('Authorization', 'Bearer '.str_repeat('z', 64))->getJson('/api/v1/guest/quote-requests/'.$q->public_id)->assertNotFound();
    $this->withHeader('Authorization', 'Bearer '.$credential)->getJson('/api/v1/guest/quote-requests/'.$q->public_id)->assertOk();
    $q->forceFill(['guest_expires_at' => now()->subSecond()])->save();
    $this->withHeader('Authorization', 'Bearer '.$credential)->getJson('/api/v1/guest/quote-requests/'.$q->public_id)->assertNotFound();
});

it('verifies quote contact only with the request-specific short lived code', function (): void {
    $credential = 'y'.str_repeat('q', 63);
    $code = '314159';
    $q = QuoteRequest::factory()->create(['guest_credential_hash' => hash('sha256', $credential), 'guest_expires_at' => now()->addDay(), 'contact_verification_code_hash' => hash('sha256', $code), 'contact_verification_expires_at' => now()->addMinutes(10)]);
    $this->postJson('/api/v1/guest/quote-request/verify', ['request_id' => $q->public_id, 'credential' => $credential, 'code' => '000000'])->assertUnprocessable();
    $this->postJson('/api/v1/guest/quote-request/verify', ['request_id' => $q->public_id, 'credential' => $credential, 'code' => $code])->assertOk();
    expect($q->fresh()->contact_verified_at)->not->toBeNull()->and($q->fresh()->contact_verification_code_hash)->toBeNull();
});

it('rotates and resends guest verification codes without revealing whether a request exists', function (): void {
    Mail::fake();
    $credential = 'r'.str_repeat('x', 63);
    $quote = QuoteRequest::factory()->create(['guest_credential_hash' => hash('sha256', $credential),
        'guest_expires_at' => now()->addDay(), 'contact_verification_code_hash' => hash('sha256', '111111'),
        'contact_verification_expires_at' => now()->subMinute()]);
    $response = $this->postJson('/api/v1/guest/quote-request/resend-verification', [
        'request_id' => $quote->public_id, 'credential' => $credential,
    ])->assertOk()->assertJsonPath('message', 'If the request can be verified, a new code has been sent.');
    expect($quote->fresh()->contact_verification_code_hash)->not->toBe(hash('sha256', '111111'))
        ->and($quote->fresh()->contact_verification_expires_at->isFuture())->toBeTrue();
    Mail::assertQueued(QuoteRequestVerificationMail::class);
    $this->postJson('/api/v1/guest/quote-request/resend-verification', [
        'request_id' => str_repeat('0', 26), 'credential' => $credential,
    ])->assertOk()->assertExactJson($response->json());
    Mail::assertQueuedCount(1);
});

it('revokes the guest credential when a verified matching account claims a request', function (): void {
    $credential = 'c'.str_repeat('q', 63);
    $quote = QuoteRequest::factory()->create(['contact_email' => 'claim@example.test', 'guest_credential_hash' => hash('sha256', $credential),
        'guest_expires_at' => now()->addDay(), 'contact_verified_at' => now()]);
    $customer = User::factory()->create(['email' => 'claim@example.test', 'email_verified_at' => now()]);
    $this->actingAs($customer, 'web')->withHeader('Authorization', 'Bearer '.$credential)
        ->postJson('/api/v1/guest/quote-requests/'.$quote->public_id.'/claim')->assertOk()->assertJsonPath('data.account_linked', true);
    expect($quote->fresh()->customer_user_id)->toBe($customer->getKey())
        ->and($quote->fresh()->guest_credential_hash)->toBeNull()
        ->and(DB::table('audit_events')->where('action', 'quote_request.account.claimed')->where('subject_id', $quote->public_id)->exists())->toBeTrue();
    $this->withHeader('Authorization', 'Bearer '.$credential)->getJson('/api/v1/guest/quote-requests/'.$quote->public_id)->assertNotFound();
});
