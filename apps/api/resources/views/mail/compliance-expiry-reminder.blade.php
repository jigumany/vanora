<x-mail::message>
# Compliance document reminder

A compliance document for **{{ $organisationName }}** expires on **{{ $expiresOn }}**. Review the organisation's compliance workspace and upload a replacement if needed.

This email does not include the document or a download link.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
