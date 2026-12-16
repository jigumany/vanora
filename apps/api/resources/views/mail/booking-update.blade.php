<h1>Booking update</h1>
<p>Your Vanora booking <strong>{{ $reference }}</strong> has been updated.</p>
<p>Status: {{ str_replace('_', ' ', (string) ($event['status'] ?? 'updated')) }}</p>
@if (! empty($event['confirmed_start_at']))
    <p>Scheduled start: {{ $event['confirmed_start_at'] }}</p>
@endif
<p>Sign in to Vanora or open your verified guest request to see the latest details.</p>
