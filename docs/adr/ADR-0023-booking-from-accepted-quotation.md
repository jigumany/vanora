# ADR-0023: Booking creation from accepted quotations

- Status: Accepted
- Context: Operational bookings need a stable, auditable commercial agreement.
- Decision: Create bookings only from the exact accepted issued quotation revision, under row locks, with one acceptance per booking, immutable snapshot and provider sequence reference.
- Alternatives: Manual booking price entry or copying live catalogue/rate data.
- Benefits: Idempotency, reproducible historical terms, one pricing path.
- Trade-offs: Assisted bookings must first create and accept a quotation.
- Consequences: Operational updates cannot alter original commercial snapshot; price changes use change orders.
- Revisit when: A separately approved non-quotation contract workflow exists.
