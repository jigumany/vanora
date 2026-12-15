# Transport operations

Phase 03 links global catalogues to tenant-specific offerings, depots, service areas, vehicles, workforce, schedules and compliance. The organisation is the ownership root. Platform catalogue permissions do not confer tenant access; tenant membership does not confer platform administration.

The operational read path for future quotation or dispatch is: confirm the tenant service is effectively enabled, evaluate collection and delivery coverage, check exact vehicle capacity and equipment, require a membership-linked eligible crew member and driver-to-vehicle authorisation, check compliance, then evaluate schedule-based availability. Each check returns structured reasons. None creates a booking hold or dispatch allocation.

Audit records for material mutations commit with the related state. The outbox is reserved for asynchronous work with an actual consumer. Phase 02's production platform lockout remains in force until real per-session MFA and recovery are implemented.

## Entity relationships

| Parent | Child | Ownership rule |
| --- | --- | --- |
| `transport_services` | `organisation_services` | A tenant configures a global offering; unique `(organisation_id, transport_service_id)`. |
| `organisations` | `depots`, `service_areas`, `vehicles`, `workforce_profiles` | Every row stores the organisation key; nested API queries use it explicitly. |
| `depots` | `service_areas`, `vehicles`, `workforce_profiles` | Composite tenant foreign keys prevent cross-organisation links. |
| `organisation_memberships` | `workforce_profiles` | One profile per membership per organisation; application role and physical capability remain separate. |
| `workforce_profiles` and `vehicles` | `driver_vehicle_authorisations` | Both sides must belong to the same organisation; authorisation is not allocation. |
| Operational subjects | `working_intervals`, `availability_exceptions`, `compliance_documents` | Subject type is an allowlist; application operations must resolve the subject under the active tenant. |

## Expected query patterns

Lists paginate by organisation and stable internal key. Depot and polygon lookups use GiST indexes and PostgreSQL/PostGIS predicates; callers must not load all resources into PHP for geographic filtering. Availability filters by `(organisation_id, resource_type, resource_id)` and bounded UTC ranges. Compliance eligibility filters required document types and current unexpired verified records for a specific subject. Dispatch may use these focused contracts later; no nearest-driver query is implemented here.

Tenant operations expose public ULIDs only: internal numeric organisation, resource and subject identifiers are omitted from API resources. Availability list queries select only the schedule/exception contract fields and remain paginated. Eligibility checks are synchronous read operations; they provide no reservation guarantee. Phase 05 must add conflict checks around actual reservations before treating a positive schedule result as bookable capacity.
