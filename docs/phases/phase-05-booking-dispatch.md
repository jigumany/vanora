# Phase 05 — booking and dispatch

Phase 05 converts accepted Phase 04 quotations into operational commitments. The booking owns immutable accepted commercial snapshots; scheduling owns requested, confirmed and operational times; reservations own exclusive resource intervals; dispatch owns manual assignments; fulfilment owns proof and exception transitions; payments own immutable manually recorded ledger entries. These boundaries are implemented as focused Laravel actions and versioned API endpoints.

The provider dispatch interface supports booking review, scheduling, manual allocation, change orders, cancellation and external payment records. Customers can view bookings, accept commercial changes, request rescheduling and cancel before custody. Assigned drivers have a constrained job workspace for stops, contacts and milestones. The MVP does not include automatic dispatch, online payment, GPS tracking, multi-vehicle jobs or route optimisation.

Operational timestamps are UTC and use the provider timezone snapshot for presentation. Database exclusion constraints prevent double reservations. Tenant and assignment queries are explicitly scoped. Production launch still requires real per-session MFA/recovery, live routing configuration, malware scanning, and approved customer terms, cancellation, insurance, delivery evidence and payment procedures.

The payment state derives unpaid, partially_paid, paid, overpaid, refund_pending and refunded from the immutable payment ledger and accepted booking total.
