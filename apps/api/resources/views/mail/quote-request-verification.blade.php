<p>Your quote request contact verification code is:</p><p><strong>{{ $verificationCode }}</strong></p><p>Enter this code in your quote request session. It expires in 30 minutes. If you did not request a quote, ignore this email.</p>
@if ($accessCredential)
<p>Your private request access credential is:</p><p><code>{{ $accessCredential }}</code></p><p>Keep it private. It is required with the emailed verification code to view this request.</p>
@endif
