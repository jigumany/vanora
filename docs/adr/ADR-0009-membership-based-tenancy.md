# ADR-0009: Membership-based organisation tenancy

- Status: Accepted for the MVP
- Context: Users can belong to multiple transport businesses; independent drivers are single-member organisations.
- Decision: Use a shared PostgreSQL schema with explicit `organisation_id` ownership, membership records, scoped operations and authorization policies. Public ULIDs are identifiers, not access controls.
- Alternatives: Separate database/schema per tenant; a single organisation foreign key on users; global ORM scope as the sole boundary.
- Consequences: Shared-schema operations are efficient and support cross-organisation users, while every tenant query and nested mutation must enforce ownership. PostgreSQL RLS is deferred defense in depth.
- Revisit when regulatory isolation or scale requirements justify a different storage boundary.

## Recovery implementation note (2026-12-08)

Organisation routes resolve an explicit immutable request context and scope nested membership, invitation and audit IDs under that organisation. PostgreSQL feature tests use two real owners and prove cross-tenant reads and writes are denied; invitation acceptance and last-owner operations are separately concurrency-tested with independent processes. The test suite currently reports 46 passed and 242 assertions. Public ULIDs remain identifiers only. PostgreSQL RLS remains deferred defense in depth.
