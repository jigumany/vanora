# Domain boundaries

Vanora is a Laravel modular monolith. HTTP controllers, Form Requests, Resources, policies, jobs and Eloquent models retain their framework locations. Domain actions encapsulate transactions and business decisions; no generic repository sits between them and Eloquent.

Phase 02 owns identity, memberships, tenant context, RBAC, audit and the outbox. Operational actions receive the immutable `TenantContext` and constrain every tenant-owned query by `organisation_id`. The public ULID identifies a row but never grants access. A model policy checks current persisted membership and permission state. Composite foreign keys protect tenant-owned relationships where applicable.

Phase 03 boundaries are `Services` (global catalogue and tenant offering configuration), `Depots` (operating bases), `Geography` (PostGIS coverage), `Fleet` (vehicles, capacity and equipment), `Workforce` (membership-linked crew and driver authorisation), `Availability` (recurring schedules and absolute exceptions), and `Compliance` (private documents and eligibility). These capabilities may depend on Phase 02 access/audit contracts. They must not depend on pricing, inventory, bookings or dispatch.

Phase 04 should consume service configuration, exact vehicle dimensions and payload, crew requirements, geographical coverage and structured operational eligibility. Phase 05 should add reservation conflict checks to Phase 03's schedule-based availability; current availability is not a booking guarantee.
