<h1>New website enquiry for {{ $enquiry['organisation'] }}</h1>
<p>
    <strong>From:</strong> {{ $enquiry['name'] }}
    @if ($enquiry['email']) &lt;{{ $enquiry['email'] }}&gt; @endif
    @if ($enquiry['phone']) · {{ $enquiry['phone'] }} @endif
</p>
@if($enquiry['phone'])<p><strong>Telephone:</strong> {{ $enquiry['phone'] }}</p>@endif
<p><strong>Subject:</strong> {{ $enquiry['subject'] }}</p>
<p>{!! nl2br(e($enquiry['message'])) !!}</p>
