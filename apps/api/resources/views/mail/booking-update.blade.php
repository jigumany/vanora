<h1>{{ $brand }} booking update</h1>
<p>Your booking <strong>{{ $reference }}</strong> has been updated.</p>
<p>Status: {{ str_replace('_', ' ', (string) ($event['status'] ?? 'updated')) }}</p>
@if (in_array($event['kind'] ?? '', ['payment', 'refund_paid'], true) && isset($event['amount_minor'], $event['currency']))
    <p>{{ ($event['kind'] ?? '') === 'refund_paid' ? 'Refund recorded:' : 'Payment recorded:' }} {{ strtoupper((string) $event['currency']) }} {{ number_format(((int) $event['amount_minor']) / 100, 2) }}.</p>
    <p>Open your secure booking portal to download the payment receipt.</p>
@endif
@if (! empty($event['confirmed_start_at']))
    <p>Scheduled start: {{ $event['confirmed_start_at'] }}</p>
@endif
<p>Sign in to Vanora or open your verified guest request to see the latest details.</p>
@if ($contactEmail || $contactPhone)
<p>For help, contact {{ $brand }}@if ($contactEmail) at <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>@endif@if ($contactPhone) or call <a href="tel:{{ preg_replace('/[^+0-9]/', '', $contactPhone) }}">{{ $contactPhone }}</a>@endif.</p>
@endif
