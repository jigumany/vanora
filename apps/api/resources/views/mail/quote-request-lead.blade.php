<h1 style="color:#1800ff">New quotation request</h1>
<p><strong>{{ $details['organisation'] }}</strong> received a new request.</p>
<p><strong>Customer:</strong> {{ $details['customer_name'] }} · <a href="mailto:{{ $details['customer_email'] }}">{{ $details['customer_email'] }}</a>
@if ($details['customer_phone']) · <a href="tel:{{ $details['customer_phone'] }}">{{ $details['customer_phone'] }}</a>@endif</p>
<p><strong>Service:</strong> {{ $details['service'] }}<br>
<strong>Collection:</strong> {{ $details['collection'] }}<br>
<strong>Delivery:</strong> {{ $details['delivery'] }}<br>
<strong>Preferred date:</strong> {{ $details['preferred_date'] }}<br>
<strong>Preferred window:</strong> {{ $details['preferred_window'] ?: 'Flexible' }}</p>
<h2>Items</h2>
@if (count($details['items']))
<ul>@foreach ($details['items'] as $item)<li>{{ $item['name'] }} × {{ $item['quantity'] }}</li>@endforeach</ul>
@else
<p>No item list was supplied. Review any customer photographs in the authorised CRM request.</p>
@endif
@if ($details['instructions'])<p><strong>Customer instructions:</strong> {{ $details['instructions'] }}</p>@endif
@if ($details['preliminary_estimate'])
<p><strong>Preliminary estimate:</strong> {{ $details['preliminary_estimate']['currency'] }} {{ number_format($details['preliminary_estimate']['total_minor'] / 100, 2) }}</p>
@endif
<p>An online estimate, if shown, is preliminary and non-binding. Review the request and current pricing before issuing a quotation.</p>
<p><a href="{{ $details['crm_url'] }}" style="display:inline-block;background:#1800ff;color:#fff;padding:12px 18px;border-radius:8px;text-decoration:none">Review request in CRM</a></p>
