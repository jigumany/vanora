# ADR-0021: Phase 04 quotation snapshots and acceptance lifecycle

- **Status:** Accepted
- **Date:** 2026-12-15
- **Context:** Providers need reproducible prices from tenant-owned rates and changing operational inputs; customers need a secure way to review and accept an offer.
- **Decision:** Each quotation revision stores a commercial snapshot of the request, inventory, route/capacity/labour assessment, rate version, itemised integer-minor-unit price and terms. Issued revisions and line items are immutable. A correction creates a new revision. Acceptance is a row-locked, idempotent record bound to the current unexpired fixed or manually reviewed revision, amount, currency and terms version.
- **Guest access:** Guest credentials are random, request-specific, hashed at rest, email verified, rate limited and never placed in URLs. Claiming a request requires an authenticated active account with a matching verified email, then revokes the guest credential.
- **Consequences:** Acceptance emits an outbox event but does not create a booking, reserve availability, allocate a vehicle or collect payment. Pricing and inventory inputs remain tenant scoped; public identifiers are not authorization.
- **Alternatives:** Mutable quote rows, client-submitted pricing, emailed links containing credentials, or treating acceptance as a booking.
- **Revisit when:** A later phase explicitly authorizes bookings, reservations, payment or stronger customer notification integration.
