# Phase 06 inventory recognition

## Domain boundary

The intelligence domain converts customer photographs into reviewable inventory suggestions. It does not determine price, vehicle fit, workforce, route, availability, capacity, quotation, booking, or payment. Confirmed rows enter the existing Phase 04 inventory snapshot path; all subsequent quotation logic remains authoritative.

The lifecycle is:

1. A customer or authorized provider uploads JPEG, PNG, or WebP to the private `intelligence` disk. Request ownership and active tenant membership are checked before every operation.
2. The API verifies actual MIME type, image decoder format, byte size, pixel dimensions, and request image count. SHA-256 duplicate detection is serialized on the quote request row.
3. An asynchronous preparation worker decodes, applies EXIF orientation, resizes, re-encodes JPEG derivatives, removes source metadata through re-encoding, and writes private preview/analysis files. The raw source stays quarantined. Production analysis remains unavailable until the configured malware scanner explicitly approves an image.
4. A queued analysis captures a hash of the exact image set and provider/model/prompt/schema version. It uses idempotency, row locks, a partial unique active-job index, bounded retries, tenant/global locked usage budgets, and stale-worker recovery.
5. The provider must return the versioned strict JSON schema. Application validation independently checks every field and image reference. Results retain suggestion summaries and operational usage only; provider response bodies, image bytes, prompts containing personal data, and credentials are not written to logs.
6. A person edits descriptions and counts, resolves possible duplicate views, may choose a suggested catalogue match, supplies actual measurements where known, and confirms. AI estimates never become verified measurements. Catalogue defaults retain `catalogue_estimate`; custom items with no actual measurements use `unknown` provenance.
7. Confirmation transactionally adds request items, audits the action, and emits an outbox event. Reconfirmation is idempotent. Existing manually entered rows remain intact. Any issued quotation or booking locks image and inventory changes.

## Access and privacy

Image keys are random and private; original filenames are sanitized display labels. No public storage URL exists. Preview endpoints stream re-encoded JPEGs only after the same guest credential/customer ownership/provider membership check as the image record. Operations endpoints expose aggregate counts, token/cost estimates, failure classes, and catalogue aliases, never images or customer contact data.

Guest access uses the existing hashed, expiring quote-request credential in the Authorization header. The high-entropy credential authorizes access to that request's quote and private photos; it is returned only once at direct guest request creation, never placed in a URL or audit payload, and must be saved by the guest to reopen the request. Direct guest quote requests do not require email verification to view or manage their request. Email verification is requested when a guest creates a booking. Provider access is constrained to the active organisation and quote request, with the intelligence and existing quote-request permissions. Platform operations remain behind the verified MFA middleware and distinct aggregate/alias permissions.

Defaults retain raw photographs for 30 days, prepared files and thumbnails for 90 days, and analysis results for 365 days. Configure `INTELLIGENCE_ORIGINAL_RETENTION_DAYS`, `INTELLIGENCE_PREPARED_RETENTION_DAYS`, and `INTELLIGENCE_RESULT_RETENTION_DAYS`. The daily `intelligence:cleanup-images` command removes expired files and records; deletion of a quote request cascades its analysis data. Storage backups inherit the platform backup retention policy and must be governed separately.

Production defaults to the OpenAI Responses adapter, but requires an explicit model, key, cost limits, and malware-scanner integration. The fake provider is prohibited in production. The OpenAI adapter sends prepared JPEGs with `store:false`, handles refusal/incomplete/error responses, and stores only token counts and a bounded provider reference. The adapter uses the documented [image input](https://developers.openai.com/api/docs/guides/images-vision) and [Structured Outputs](https://developers.openai.com/api/docs/guides/structured-outputs) contracts. OpenAI states API data is not used for training by default; abuse-monitoring logs may retain content for up to 30 days. `store:false` is not a zero-retention promise. Model and per-token prices change, so configure an explicit model and estimate rather than hardcode catalog values; consult the current [model](https://developers.openai.com/api/docs/models), [pricing](https://developers.openai.com/api/docs/pricing), and [data control](https://developers.openai.com/api/docs/guides/your-data) pages before deployment. Do not enable customer photo analysis until provider data processing, contractual terms, regional transfer, and retention have been reviewed for the intended deployment.

No API key or live credential is committed. The deterministic fake and HTTP fixtures support local and isolated acceptance verification. If the provider is unavailable, misconfigured, over budget, or production scanning is not configured, customers may proceed through manual inventory entry and provider review.

## Operations

Use the platform inventory recognition panel for 30-day aggregates and catalogue alias management. Alert on repeated provider timeouts/authentication errors, elevated failed or review rates, budget exhaustion, old queued jobs, and image-preparation failures. Configure queue workers for the `INTELLIGENCE_QUEUE` queue and run the scheduler. Do not use raw customer images for operator diagnostics.

The customer UI is available in the quotation request flow and the private request access page. The provider workspace allows recognition retry, edit, and confirmation before quotation generation. A failed analysis can always be handled using the existing measured-item form.
