# ADR-0029: Private image recognition pipeline

Status: Accepted for Phase 06

## Decision

Keep quote-request photographs on a non-public private disk. Validate file bytes, MIME, decoder format, dimensions, and per-request counts before storage. Prepare bounded re-encoded derivatives asynchronously. Keep raw files quarantined and block production analysis until malware scanning is available and approves the file. Apply the same tenant/customer/guest ownership checks to upload, listing, preview, and deletion.

## Consequences

Images require asynchronous preparation and explicit retention cleanup. No unauthenticated CDN URLs are issued. Production recognition is intentionally unavailable before scanner integration; manual inventory entry remains available.
