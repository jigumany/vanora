<h1>{{ $brand }} quotation update</h1>
<p>There is an update to quotation <strong>{{ $reference }}</strong>.</p>
@if (! empty($details['revision']))
<p>Revision {{ $details['revision'] }}.</p>
@endif
@if (! empty($details['amount_minor']) && ! empty($details['currency']))
<p>Amount: {{ strtoupper((string) $details['currency']) }} {{ number_format(((int) $details['amount_minor']) / 100, 2) }}.</p>
@endif
<p>Open the Vanora customer portal to review your quotation and next steps:</p>
<p><a href="{{ $portalUrl }}">Open your secure quote request</a></p>
@if ($contactEmail || $contactPhone)
<p>For help, contact {{ $brand }}@if ($contactEmail) at <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>@endif@if ($contactPhone) or call <a href="tel:{{ preg_replace('/[^+0-9]/', '', $contactPhone) }}">{{ $contactPhone }}</a>@endif.</p>
@endif
<p>If you do not recognise this request, contact the transport provider directly.</p>
