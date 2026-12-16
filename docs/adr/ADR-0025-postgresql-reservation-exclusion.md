# ADR-0025: PostgreSQL reservation exclusion constraints

- Status: Accepted
- Context: Availability checks can race across app processes and organisations.
- Decision: Use PostgreSQL GiST exclusion constraints over half-open timestamp ranges for tenant resources and physical workforce identities.
- Alternatives: Application-only checks, Redis locks or a separate scheduling service.
- Benefits: Database-authoritative double-booking prevention and cross-tenant human-resource protection.
- Trade-offs: PostgreSQL extension and constraint errors are part of the application contract.
- Consequences: Reservation writes are transactional; conflicts map to a stable conflict response.
- Revisit when: The authoritative booking store changes.
