# Compliance management

Compliance document categories are global catalogue data with a controlled subject type (`organisation`, `vehicle` or `workforce`). Tenant owners and administrators configure which categories are required for each subject type. No category is universally mandatory by default. Eligibility requires every configured required document to be verified, current and not superseded; dates are checked at query time.

Uploads are limited to PDF, JPEG and PNG, are size bounded, hashed and stored by an unpredictable tenant-prefixed key on the private `compliance` disk. Original filenames are response metadata only. Tenant metadata reads, tenant uploads, tenant reviews and private downloads have separate permissions. Platform compliance review uses a separately permissioned MFA guarded route. Mutations write audit events in the same transaction as the state change.

Expiry reminders are deduplicated by document, expiry date and threshold, then written to the transactional outbox. The outbox relay dispatches notifications to the organisation contact email; messages disclose only the organisation and expiry date, not document contents or a download URL. Thresholds are configured by `COMPLIANCE_REMINDER_DAYS` (default `30,7,1`). Superseded documents are excluded.

No production-grade malware scanner is currently integrated. The API therefore returns HTTP 503 for production uploads until scanning is implemented. Local and testing uploads remain available for the isolated application workflows. Document verification is an operational review and does not independently certify legal compliance.
