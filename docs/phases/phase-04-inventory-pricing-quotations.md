# Phase 04 inventory, pricing and quotations

Phase 04 builds the quote-request-to-offer workflow on top of the Phase 03 provider, service and fleet capabilities. Its acceptance record and remaining gate are maintained in the [Phase 04 traceability ledger](phase-04-acceptance.md).

## Implemented boundaries

- The global inventory catalogue contains illustrative estimates and immutable request snapshots.
- Capacity returns conservative indicative suitability or manual review; it does not claim to solve three-dimensional packing, reserve capacity or promise availability.
- Routing uses a provider interface. Local acceptance uses deterministic fixtures; production credentials stay server side and missing credentials produce a review state.
- Provider-owned rate cards use immutable published versions and the integer pricing rules documented in [the pricing engine](../architecture/pricing-engine.md).
- Issued quotation revisions are immutable. Acceptance creates an auditable agreement record and outbox event only.
- Guest credentials are scoped, hashed, email-verified and revocable through matched-account claim. Verification can be resent through a throttled, non-enumerating endpoint that rotates the short-lived code.

## Phase boundary

Bookings, schedule reservations, dispatch, driver/vehicle allocation, marketplace matching, payments, payouts, live GPS, AI inventory recognition and mobile applications are excluded. Full per-session MFA/recovery and production malware scanning remain prior launch restrictions. See [the routing contract](../architecture/routing-integration.md), [inventory model](../architecture/inventory-model.md), [rate-card rules](../architecture/rate-card-versioning.md) and [quotation lifecycle](../architecture/quotation-lifecycle.md) for implementation details.
