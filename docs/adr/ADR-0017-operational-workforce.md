# ADR-0017: Operational workforce and global identity

- Status: Accepted; Phase 03 verification evidence is tracked in the acceptance ledger.
- Context: A global user may belong to several organisations, while driving and loading are physical capabilities rather than login roles.
- Decision: Attach one operational workforce profile to an organisation membership. Keep membership, operational status, driving verification and vehicle authorisation separate. Use same-tenant composite keys.
- Alternatives: Store organisation directly on users, create shadow user accounts for staff, infer driving from RBAC role.
- Advantages: An owner can also drive, and a person can serve several tenants without identity duplication.
- Disadvantages: Non-login staff require an invitation/membership path in this MVP.
- Consequences: Dispatch must check all four states, not merely a user role or a vehicle default.
- Revisit when verified non-login workforce identity is required.
