# Audit and transactional outbox

## Audit

Significant identity, organisation, membership, invitation, ownership and platform mutations write audit events in the same transaction as their state change. Rows include actor, organisation when scoped, action, subject, sanitized before/after data, reason where required, request correlation ID and UTC timestamp. Paginated tenant reads are explicitly organisation-scoped and platform reads require the platform audit permission.

Sensitive passwords, reset/invitation tokens, session IDs, cookies and credentials are excluded by allowlisted event payloads and sanitization. A PostgreSQL trigger rejects normal update/delete attempts. This protects against accidental application mutation, not a database owner who can alter the trigger; external immutable storage and retention policy are future compliance decisions.

## Outbox

Organisation registration and invitation issuance commit their outbox event with the business rows. The scheduler claims eligible events in a short PostgreSQL transaction using `FOR UPDATE SKIP LOCKED`, marks a lease and dispatches Horizon jobs after commit. A stale processing lease can be reclaimed. Consumers verify the attempt number and current invitation state, send mail outside the claim transaction, then remove encrypted token material from the completed payload. Invitation rows keep only a SHA-256 token hash; the recoverable token is encrypted in the short-lived outbox payload so delivery can occur after commit.

Failures store only an exception class, back off and become visible terminal failures after the configured maximum. `vanora:outbox-retry {eventId}` requeues one terminal failure. This is at-least-once processing: if SMTP accepts a message and the worker crashes before completion is recorded, a duplicate email can be sent. Exactly-once external delivery is not claimed. A real tenant-specific consumer must establish and clear `TenantContext` in `finally`; success and exception cleanup are covered by tests.
