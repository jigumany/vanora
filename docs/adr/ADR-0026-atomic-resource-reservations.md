# ADR-0026: Temporary reservation holds and atomic allocation

- Status: Accepted
- Context: Dispatch needs to hold several physical resources together while preserving prior assignments on failed reassignment.
- Decision: Store grouped held/confirmed reservations with expiry, and replace allocation groups within one database transaction.
- Alternatives: Independent per-resource reservations or Redis-only temporary holds.
- Benefits: Atomic groups, automatic expiry and rollback-safe reassignment.
- Trade-offs: Expiry worker must run regularly; PostgreSQL remains required.
- Consequences: Every allocation uses the common reservation service.
- Revisit when: Operational volume requires a durable external scheduler.
