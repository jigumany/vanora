# VANORA — PHASE 03: TRANSPORT OPERATIONS, FLEET, WORKFORCE AND AVAILABILITY

## 1. Role and objective

Act as a Principal Software Engineer, Senior Laravel Architect, PostgreSQL/PostGIS Engineer and Logistics Systems Specialist.

Implement Phase 03 of Vanora, a production-oriented multi-tenant logistics SaaS platform and transport marketplace for the United Kingdom.

The objective is to establish the complete operational foundation required by the future inventory, quotation, booking and dispatch engines.

Prioritise:

- Rapid MVP delivery.
- Laravel framework conventions.
- Object-oriented programming.
- SOLID principles.
- Pragmatic Domain-Driven Design.
- Database integrity.
- Tenant isolation.
- Maintainability.
- Production performance.
- Automated verification.

Implement the actual functionality. Do not return an architecture proposal without implementation.

## 2. Existing project context

Repository:

`D:/Development/Projects/vanora`

Existing technology stack:

- Laravel.
- PHP.
- PostgreSQL with PostGIS.
- Redis.
- Laravel Horizon.
- Laravel Sanctum.
- Next.js.
- React and TypeScript.
- Tailwind CSS.
- Docker Compose.
- Pest.
- Pint.
- Larastan.
- Vitest.
- Playwright.
- GitHub Actions.

Docker Desktop has recovered after restarting its stuck WSL virtual machine.

All eight services have reportedly started, API readiness returned ready, and frontend TypeScript checks passed.

Do not reinstall the application or recreate the infrastructure.

Preserve all existing database records, Docker volumes, source code and dependency lockfiles.

## 3. Mandatory preliminary inspection and Phase 02 gate

Before implementing Phase 03:

1. Read AGENTS.md.
2. Read README.md.
3. Read the product requirements and MVP scope.
4. Read all relevant ADRs.
5. Read Phase 01 and Phase 02 implementation records.
6. Read the Phase 02 acceptance checklist.
7. Inspect the existing domain structure.
8. Inspect authentication, RBAC and tenant context.
9. Inspect audit and transactional outbox implementations.
10. Inspect the database schema.
11. Inspect frontend conventions.
12. Inspect Git status and recent commits.
13. Verify Docker services and application readiness.

Confirm that Phase 02 has actually satisfied its mandatory acceptance criteria.

Specifically verify:

- Authentication and session security.
- Organisation membership management.
- Tenant isolation.
- Ownership protection.
- Invitation workflows.
- Platform RBAC.
- Audit logging.
- Transactional outbox.
- Required concurrency tests.
- Browser and CSRF verification.
- Privileged MFA or approved fail-closed production restrictions.

If Phase 02 contains remaining mandatory implementation defects, resolve them within the existing specification and verify the fixes before starting Phase 03.

If Phase 02 remains blocked by a genuine unresolved issue, report that blocker and do not build insecure operational functionality on top of it.

Do not consider Docker recovery or a passing TypeScript check sufficient evidence of Phase 02 completion.

## 4. Requirements traceability

Create:

`docs/phases/phase-03-acceptance.md`

Maintain a permanent requirements checklist containing:

- Requirement identifier.
- Description.
- Implementation status.
- Relevant source files.
- Automated tests.
- Verification evidence.
- Outstanding blockers.

Use the checklist throughout implementation.

Do not mark requirements as verified solely because code exists.

## 5. Scope

Implement the following business capabilities:

1. Transport service catalogue.
2. Organisation-specific services.
3. Depot management.
4. Geographical service areas.
5. Vehicle type catalogue.
6. Vehicle management.
7. Vehicle dimensions and payload.
8. Vehicle equipment and capabilities.
9. Driver profiles.
10. Driver-to-vehicle authorisation.
11. Additional workforce and loading assistants.
12. Driver and vehicle availability.
13. Recurring working schedules.
14. Availability exceptions.
15. Operational compliance documents.
16. Resource eligibility.
17. Business management interfaces.
18. Platform catalogue administration.
19. API documentation.
20. Automated testing.

Explicitly out of scope:

- Inventory catalogue.
- AI image analysis.
- Pricing calculations.
- Rate cards.
- Quotations.
- Customer bookings.
- Booking reservations.
- Automated dispatch.
- Driver ranking.
- Live GPS tracking.
- Route optimisation.
- Payments.
- Native mobile applications.
- Public marketing websites.

Do not implement Phase 04 or Phase 05 functionality prematurely.

## 6. Architectural boundaries

Maintain the existing Laravel modular monolith.

Suggested domain modules:

```text
app/Domains/
├── Services/
├── Geography/
├── Depots/
├── Fleet/
├── Workforce/
├── Availability/
└── Compliance/
```

These are proposed boundaries, not mandatory directory names.

Inspect existing conventions and reuse established modules where appropriate.

Do not move existing Phase 02 functionality unnecessarily.

Within each module, introduce focused actions, models, policies, queries, enums, DTOs and value objects only where required.

Rules:

- Controllers remain thin.
- Form Requests validate HTTP input.
- API Resources transform output.
- Policies enforce resource-level authorisation.
- Business rules belong in domain actions or services.
- Complex read operations may use focused query objects.
- Eloquent remains the default persistence mechanism.
- Avoid generic repositories.
- Avoid generic CRUD services that conceal business rules.
- Avoid premature interfaces and abstract base classes.
- Use dependency injection for genuine dependencies.
- Use explicit transaction boundaries.
- Use existing audit and outbox capabilities.
- Do not introduce microservices.

Document module ownership and permitted dependencies.

Future pricing and booking modules must consume documented operational capabilities without duplicating operational rules.

## 7. Transport service catalogue

### Requirements

Implement a global platform-owned service catalogue.

Initial services:

- Man with a van.
- Single-item delivery.
- Furniture delivery.
- Appliance delivery.
- Multi-item delivery.
- Small house removals.
- Flat removals.
- Student removals.
- Marketplace collection.
- Store collection.
- Office relocations.
- Same-day delivery.

Use stable service codes.

Suggested platform service attributes:

- Internal identifier.
- Public identifier.
- Unique code.
- Name.
- Description.
- Active status.
- Display order.
- Created and updated timestamps.

The catalogue must be managed by appropriately authorised platform administrators.

Seed the catalogue idempotently.

Do not hardcode every transport service as a PHP enum.

Services are configurable business data rather than a fixed application lifecycle.

### Organisation services

Create an organisation-specific service configuration.

An organisation may enable multiple platform services.

Suggested attributes:

- Organisation ID.
- Service ID.
- Enabled status.
- Organisation-specific public description.
- Minimum booking notice.
- Maximum advance booking period, where required.
- Minimum crew size.
- Whether additional labour is available.
- Whether manual review is required.
- Whether same-day requests are accepted.

Support associations between organisation services and eligible vehicle types.

Do not implement prices, rate cards or pricing formulas.

These belong to Phase 04.

### Business rules

- Disabled platform services cannot be enabled for new work.
- Disabled organisation services cannot receive new requests in future phases.
- Historical references must remain valid when services are disabled.
- Organisation service configurations cannot reference another organisation's private resources.
- Service configuration changes must be authorised and audited.

## 8. Depot management

A depot represents an organisation's operating base.

An independent driver may operate from a single base, while a larger company may have multiple depots.

Suggested depot attributes:

- Internal identifier.
- Public ULID.
- Organisation ID.
- Name.
- Internal reference.
- Address line 1.
- Address line 2.
- Town or city.
- County, where applicable.
- Postcode.
- Country code.
- Geographic coordinates.
- Timezone.
- Contact details.
- Operational status.
- Primary depot indicator.
- Created and updated timestamps.

Use GB as the initial country default.

Support:

- Create depot.
- List depots.
- View depot.
- Update depot.
- Activate depot.
- Deactivate depot.
- Set primary depot.

Store geographical locations using an appropriate PostGIS point representation with SRID 4326.

Validate coordinate ranges.

Longitude and latitude ordering must be consistent throughout the API and database.

Use spatial indexing where required.

### Depot invariants

- Every depot belongs to exactly one organisation.
- One organisation may have multiple depots.
- At most one depot may be designated primary per organisation.
- Primary-depot changes must be transactional.
- Concurrent requests must not produce multiple primary depots.
- An inactive depot cannot be used for new operational assignments.
- Referenced depots must not be destructively deleted.

Use an appropriate PostgreSQL unique constraint or partial unique index where applicable.

Do not require a paid external geocoding integration during Phase 03.

Support manually entered coordinates and a future geocoding integration boundary where needed.

## 9. Geographical service areas

Implement configurable geographical coverage using PostgreSQL and PostGIS.

The platform must eventually determine whether a provider can serve a collection and delivery location.

### Initial coverage types

Support:

1. Radius-based coverage around an operating base.
2. Explicit postcode or outward-code coverage.
3. Polygon-based geographical coverage where practical within the MVP.

Keep configuration simple and avoid implementing a complete GIS management product.

Suggested service-area attributes:

- Internal identifier.
- Public identifier.
- Organisation ID.
- Optional depot ID.
- Name.
- Coverage type.
- Radius in metres where applicable.
- PostGIS geometry or geography where applicable.
- Active status.
- Coverage purpose.
- Created and updated timestamps.

Coverage purpose should support:

- Collection coverage.
- Delivery coverage.
- Both.

Keep collection and delivery eligibility distinct.

A Preston-based provider may collect locally but deliver nationally.

Do not require both points to fall within the same local radius unless that is explicitly the organisation's policy.

### Spatial requirements

Use appropriate PostGIS functions for:

- Distance-based eligibility.
- Point-in-polygon checks.
- Spatial indexing.
- Coordinate validation.

Use metre-based distance calculations rather than comparing geographic degrees as if they were miles.

PostGIS geography types or correctly transformed coordinate systems should be used for geographic distance calculations.

Use boundary-inclusive polygon semantics where appropriate.

Validate polygon geometry and SRID.

Do not silently accept invalid or self-intersecting geographical boundaries.

### Postcode requirements

Normalise UK postcode inputs consistently.

Distinguish complete postcodes from outward-code coverage.

Do not treat postcode string prefixes as exact geographic boundaries.

Postcode matching is a separate configured coverage mechanism.

### Coverage query contract

Expose a focused domain operation that future quotation and dispatch modules can use to evaluate:

- Organisation.
- Collection location.
- Delivery location.
- Applicable service.
- Coverage eligibility.
- Rejection reasons.

Return structured results.

Do not implement nearest-driver matching or route calculations yet.

### Testing

Include tests for:

- Locations inside a configured radius.
- Locations outside a configured radius.
- Exact boundary behaviour.
- Valid polygons.
- Invalid polygons.
- Postcode normalisation.
- Collection-only coverage.
- Delivery-only coverage.
- Disabled service areas.
- Cross-tenant access.
- Spatial query correctness.

Use actual PostGIS queries in integration tests.

## 10. Vehicle type catalogue

Implement a global vehicle type catalogue.

Initial categories:

- Small van.
- Medium van.
- Large van.
- Extra-large van.
- Luton van.
- Luton van with tail lift.

Suggested attributes:

- Identifier.
- Public identifier.
- Stable code.
- Name.
- Description.
- Default internal length in millimetres.
- Default internal width in millimetres.
- Default internal height in millimetres.
- Indicative usable payload in kilograms.
- Default cargo-door dimensions where available.
- Active status.
- Display order.

Vehicle categories provide configuration defaults only.

They must not guarantee that a specific registered vehicle can carry a load.

Any seeded vehicle dimensions must be clearly identified as illustrative estimates.

Actual vehicle dimensions and payload must be verified by the transport operator before operational reliance.

## 11. Fleet management

Implement organisation-owned vehicles.

Suggested vehicle attributes:

- Internal identifier.
- Public ULID.
- Organisation ID.
- Optional depot ID.
- Vehicle type ID.
- Registration number.
- Manufacturer.
- Model.
- Model year.
- Internal reference.
- Ownership or operating arrangement where required.
- Internal cargo length.
- Internal cargo width.
- Internal cargo height.
- Usable cargo-door width.
- Usable cargo-door height.
- Optional side-door dimensions.
- Maximum usable payload.
- Optional gross vehicle weight.
- Operational status.
- Capacity verification status.
- Notes.
- Created and updated timestamps.

Use integer millimetres for dimensions.

Use a consistent integer or appropriately precise numeric representation for weights, documented explicitly.

Expose user-friendly unit conversions at the API or presentation boundary.

Do not use binary floating-point arithmetic for critical capacity or future financial invariants where exact representation is required.

### Vehicle lifecycle

Support:

- Draft.
- Active.
- Inactive.
- Under maintenance.
- Retired.

Compliance eligibility must remain separate from vehicle operational status.

A vehicle can be operationally active but temporarily ineligible because its required documentation has expired.

### Fleet workflows

Implement:

- Register vehicle.
- List vehicles.
- View vehicle.
- Update vehicle.
- Assign depot.
- Change vehicle status.
- Configure vehicle capacity.
- Configure equipment.
- Record maintenance or unavailable periods.
- Archive or retire vehicle.

### Vehicle business rules

- A vehicle belongs to one organisation.
- A vehicle's depot must belong to the same organisation.
- Vehicle registration identifiers must be normalised consistently.
- Prevent duplicate active vehicle registrations within the organisation.
- Define a safe policy for vehicles operated by more than one organisation.
- Capacity measurements must be positive where required.
- Usable payload must not exceed known physical limits.
- Retired vehicles cannot be activated accidentally.
- Vehicle status transitions must be explicit.
- Existing historical records must remain preserved.

Use database constraints to protect important relationships.

Do not rely solely on Form Request validation.

## 12. Vehicle equipment and capabilities

Implement a configurable platform equipment catalogue.

Initial equipment:

- Tail lift.
- Loading ramp.
- Furniture blankets.
- Securing straps.
- Sack trolley.
- Furniture dolly.
- Pallet truck.
- Protective packaging.

Support association between vehicles and available equipment.

Where appropriate, record quantities and relevant limitations.

Equipment must be configurable data rather than numerous hardcoded boolean columns.

The future quotation and dispatch engines must be able to determine whether a vehicle supports required handling capabilities.

Do not implement actual loading optimisation or equipment pricing.

## 13. Driver and workforce management

A driver must be associated with an organisation without permanently assigning the underlying user identity to that organisation.

Reuse the Phase 02 membership model.

### Workforce model

Support operational workforce profiles for:

- Drivers.
- Loading assistants.
- Driver/loaders.
- Other authorised transport crew where required.

A person may perform multiple operational capabilities.

Do not confuse application roles with physical workforce capabilities.

For example, a company owner may also be a driver, and a dispatcher may also assist with loading.

Suggested workforce attributes:

- Internal identifier.
- Public ULID.
- Organisation ID.
- Membership ID or equivalent authorised relationship.
- Optional depot ID.
- Employee or operator reference.
- Operational contact details where necessary.
- Workforce status.
- Driver capability.
- Loading capability.
- Relevant training or operational capabilities.
- Notes.
- Created and updated timestamps.

Reuse user identity fields rather than duplicating name, email and password unnecessarily.

Define clearly whether operational staff without login accounts are supported during the MVP.

Prefer the existing membership and invitation workflow for users requiring application access.

Do not create shadow authentication identities.

### Driver-specific attributes

Where appropriate, maintain a dedicated driver profile associated with the workforce record.

Include:

- Driving eligibility status.
- Relevant licence categories.
- Licence expiry or review dates where applicable.
- Verification status.
- Operational restrictions.
- Authorised vehicle types.
- Optional default vehicle.

Only collect information genuinely required for operations.

Do not expose sensitive driver documents through public APIs.

### Workforce workflows

Implement:

- Create workforce profile.
- Associate an eligible organisation member.
- List workforce.
- View workforce profile.
- Update workforce capabilities.
- Activate workforce member.
- Suspend workforce member.
- Deactivate workforce member.
- Assign depot.
- Configure vehicle authorisations.
- Configure loading capabilities.

### Business rules

- Workforce records belong to their organisation.
- Referenced memberships must belong to the same organisation.
- Suspended or revoked organisation memberships cannot provide application access.
- Membership status and workforce operational status remain separate.
- Suspended users cannot receive new assignments in future phases.
- Inactive drivers cannot be operationally eligible.
- A driver may be authorised for multiple vehicles.
- A vehicle may be authorised for multiple drivers.
- Do not equate vehicle authorisation with confirmed allocation.
- A default vehicle does not imply exclusivity or a booking reservation.

Ensure cross-tenant membership references cannot be introduced through request payloads or nested identifiers.

## 14. Driver and vehicle relationships

Implement explicit driver-to-vehicle authorisation.

Suggested attributes:

- Organisation ID.
- Driver ID.
- Vehicle ID.
- Authorisation status.
- Authorised by.
- Effective date where required.
- Expiry date where required.
- Created and updated timestamps.

Prevent duplicate active associations.

Validate:

- Same-organisation ownership.
- Driver eligibility.
- Vehicle status.
- Authorisation periods.
- Relevant vehicle-type requirements.

Use appropriate foreign keys, composite ownership constraints or equivalent integrity controls.

Future dispatch must be able to determine whether a particular driver is permitted to operate a particular vehicle.

Do not implement driver allocation or booking assignments during this phase.

## 15. Availability and scheduling

Implement a reusable operational availability capability.

Availability must support:

- Organisation operating hours.
- Depot operating hours where necessary.
- Driver recurring working hours.
- Loading assistant recurring working hours.
- Vehicle availability restrictions.
- Holidays.
- Leave.
- Breaks.
- Maintenance.
- Temporary unavailable periods.
- Exceptional working periods.

### Recurring schedules

Represent regular working schedules using:

- Day of week.
- Local start time.
- Local end time.
- Applicable timezone.
- Effective dates where necessary.
- Active status.

Support multiple working intervals per day.

For example:

- Monday: 08:00–12:00.
- Monday: 13:00–18:00.

Handle overnight schedules explicitly.

Do not silently interpret an end time earlier than a start time as invalid if overnight shifts are supported.

Document whether overnight intervals are split into two records or represented directly.

### Availability exceptions

Represent absolute time intervals for exceptions.

Examples:

- Driver annual leave.
- Driver sickness.
- Vehicle maintenance.
- Depot closure.
- Temporary unavailability.
- Exceptional additional working hours.

Store absolute timestamps in UTC.

Evaluate recurring local schedules using the organisation or applicable resource timezone.

Use Europe/London for the initial UK operating timezone.

Correctly handle daylight-saving transitions.

Use established date/time libraries.

Do not implement custom timezone arithmetic.

### Availability semantics

Define explicit precedence between:

1. Organisation and resource lifecycle restrictions.
2. Compliance restrictions.
3. Recurring availability.
4. Additional availability exceptions.
5. Unavailability exceptions.

A positive availability exception must not override mandatory compliance or suspension restrictions.

Document which exceptions take precedence when intervals overlap.

Use half-open intervals `[start, end)` for time-window comparisons where appropriate.

Adjacent intervals must not be treated as overlapping.

### Availability query operation

Expose a focused application or domain operation that receives:

- Organisation.
- Resource type.
- Resource identifier.
- Requested start timestamp.
- Requested end timestamp.

Return:

- Whether the resource is operationally available.
- Relevant availability intervals.
- Conflicting restrictions.
- Structured rejection reasons.

Phase 03 availability is schedule-based.

Do not create a misleading guarantee of bookable capacity.

Actual booking reservations and concurrency-safe double-booking prevention will be implemented during Phase 05.

Document how Phase 05 will extend the availability operation to account for confirmed reservations.

### Availability tests

Cover:

- Normal working hours.
- Outside working hours.
- Multiple daily intervals.
- Holidays.
- Maintenance periods.
- Overlapping exceptions.
- Adjacent intervals.
- Overnight schedules.
- Inactive resources.
- Suspended organisations.
- Daylight-saving transitions.
- Invalid requested intervals.
- Cross-tenant resource access.

Include tests for Europe/London spring-forward and autumn clock changes.

## 16. Compliance and document management

Implement a minimal but secure operational compliance capability.

Support compliance records for:

- Organisations.
- Drivers.
- Vehicles.
- Other workforce members where applicable.

Initial configurable document categories may include:

- Driving licence evidence.
- Vehicle insurance.
- Goods-in-transit insurance.
- Public liability insurance.
- Vehicle inspection or MOT evidence.
- Relevant operating authorisations.
- Training evidence.

These are configurable categories, not a definitive statement of legal requirements for every UK transport operator.

Do not hardcode all categories as universally mandatory.

Actual compliance obligations require business, legal and insurance review.

### Document records

Suggested attributes:

- Internal identifier.
- Public identifier.
- Organisation ID.
- Document type.
- Related operational resource.
- Private storage reference.
- Document reference where required.
- Issue date.
- Expiry date.
- Verification status.
- Reviewed by.
- Reviewed timestamp.
- Rejection reason.
- Created and updated timestamps.

Use explicit relationships or controlled polymorphic associations with strong ownership validation.

Prevent cross-tenant document associations.

Avoid uncontrolled polymorphic resource types.

### Verification states

Support:

- Pending review.
- Verified.
- Rejected.
- Superseded.

Derive time-based expiry eligibility from actual dates rather than relying solely on a scheduled process updating a status field.

A document must not remain eligible simply because an expiry-processing job has not executed.

### File security

Use private file storage.

Use the existing filesystem architecture.

Introduce S3-compatible storage configuration only where needed.

Do not expose document files through unrestricted public URLs.

Validate:

- File size.
- Allowed extensions.
- Actual file type.
- Authorised ownership.
- Download permissions.

Use unpredictable storage identifiers.

Do not trust original filenames as storage paths.

Implement malware scanning where an appropriate supported capability exists.

If production-grade malware scanning is unavailable, document the limitation and enforce a safe production upload restriction or quarantine policy.

Avoid introducing heavyweight document management infrastructure.

### Compliance workflows

Implement:

- Upload document.
- List authorised documents.
- View document metadata.
- Securely retrieve document.
- Submit document for review.
- Approve document where authorised.
- Reject document.
- Replace or supersede document.
- Detect expired documents.
- Identify missing configured documents.

Document verification must not be presented as independent legal certification.

### Expiry reminders

Use the existing Laravel Scheduler, Horizon and transactional outbox where appropriate.

Implement configurable expiry notifications.

Initial suggested reminder thresholds:

- 30 days.
- 7 days.
- 1 day.

Prevent duplicate reminders for the same document, expiry date and threshold.

Test reminder processing and retry behaviour.

Do not send notifications for superseded or irrelevant documents.

## 17. Resource eligibility

Introduce focused operational eligibility operations.

Avoid one enormous service containing every business rule.

Provide understandable, composable checks for:

- Organisation eligibility.
- Organisation service eligibility.
- Driver eligibility.
- Vehicle eligibility.
- Driver-to-vehicle authorisation.
- Configured compliance requirements.
- Geographical coverage.
- Schedule-based availability.

Return structured reason codes rather than only true or false.

Example reason codes:

```text
ORGANISATION_SUSPENDED
ORGANISATION_NOT_APPROVED
SERVICE_DISABLED
COLLECTION_OUTSIDE_COVERAGE
DELIVERY_OUTSIDE_COVERAGE
DRIVER_INACTIVE
DRIVER_MEMBERSHIP_REVOKED
DRIVER_NOT_AUTHORISED
VEHICLE_INACTIVE
VEHICLE_UNDER_MAINTENANCE
DOCUMENT_EXPIRED
DOCUMENT_REQUIRED
CAPACITY_UNVERIFIED
RESOURCE_UNAVAILABLE
```

These codes are illustrative.

Maintain a consistent, documented contract.

Separate:

- Eligibility.
- Availability.
- Capacity suitability.
- Future booking allocation.

Do not implement ranking, automatic matching or pricing.

Do not expose sensitive compliance details to unauthorised callers.

Organisation approval from Phase 02 must not automatically imply complete transport compliance.

Document how configured compliance policies determine operational eligibility.

## 18. Database design

Use existing PostgreSQL conventions.

Expected tables or equivalent structures include:

```text
services
organisation_services
organisation_service_vehicle_types

depots
service_areas
service_area_postcodes

vehicle_types
vehicles
equipment_types
vehicle_equipment

workforce_members
driver_profiles
driver_vehicle_authorisations

working_schedules
availability_exceptions

compliance_document_types
compliance_documents
compliance_requirements
compliance_reminders
```

These are conceptual suggestions.

Inspect existing schema and avoid unnecessary duplication.

Do not create tables without a genuine requirement.

Requirements:

- Foreign keys.
- Unique constraints.
- Appropriate non-null constraints.
- Appropriate check constraints.
- Tenant ownership integrity.
- Spatial indexes.
- Composite indexes based on actual query patterns.
- Explicit deletion behaviour.
- Public ULIDs for externally exposed resources where consistent with Phase 02.
- UTC timestamps.
- Safe forward migrations.

Review opportunities to enforce same-organisation relationships using composite foreign keys or equivalent database integrity protections.

Avoid indiscriminate soft deletes.

Prefer explicit lifecycle states for operational resources.

Create factories and idempotent seeders.

Document the final entity relationship model using Mermaid.

## 19. RBAC and tenant isolation

Extend the existing Phase 02 permission model.

Do not create a second permission system.

Add granular operational permissions for implemented capabilities.

Suggested permission categories:

```text
organisation.services.view
organisation.services.manage

organisation.depots.view
organisation.depots.manage

organisation.coverage.view
organisation.coverage.manage

organisation.fleet.view
organisation.fleet.manage

organisation.workforce.view
organisation.workforce.manage

organisation.availability.view
organisation.availability.manage

organisation.compliance.view
organisation.compliance.upload
organisation.compliance.manage

platform.services.manage
platform.vehicle-types.manage
platform.equipment-types.manage
platform.compliance.review
```

Follow existing permission naming conventions.

Update seeded role definitions and the permission matrix.

Suggested responsibilities:

- Owners: operational administration.
- Administrators: authorised operational management.
- Dispatchers: operational reads and scheduling capabilities.
- Drivers: restricted access to their own operational profile and permitted resources.
- Finance: no automatic access to sensitive driver documents.
- Platform compliance officers: explicitly authorised document review.
- Viewers: restricted read-only access.

Every tenant-owned operation must enforce the existing tenant context and relevant resource-level policy.

Test nested resource ownership.

Never trust organisation identifiers submitted in request bodies.

Ensure background jobs establish and clear tenant context.

## 20. Audit and domain events

Reuse the existing audit and transactional outbox mechanisms.

Record significant operations, including:

- Service enabled or disabled.
- Depot created or updated.
- Primary depot changed.
- Service area changed.
- Vehicle registered.
- Vehicle capacity changed.
- Vehicle status changed.
- Driver profile activated or suspended.
- Driver vehicle authorisation granted or revoked.
- Availability exception created or removed.
- Compliance document uploaded.
- Compliance document verified or rejected.

Capture relevant actor, organisation, resource, action, reason and before-and-after values.

Do not record unnecessary sensitive document contents or credentials.

Use domain events for actual asynchronous requirements.

Examples:

- VehicleStatusChanged.
- WorkforceStatusChanged.
- ComplianceDocumentVerified.
- ComplianceDocumentExpiring.
- ComplianceEligibilityChanged.

Do not create an event for every database update without a consumer or documented business need.

Critical business changes and corresponding audit/outbox records must remain transactionally consistent.

## 21. REST API

Use existing API versioning, response conventions and correlation identifiers.

Implement the following endpoint families or documented equivalents.

### Platform catalogues

```text
GET /api/v1/catalogues/services
GET /api/v1/catalogues/vehicle-types
GET /api/v1/catalogues/equipment-types
```

Provide appropriately protected platform administration endpoints for catalogue management.

### Organisation services

```text
GET   /api/v1/organisations/{organisation}/services
POST  /api/v1/organisations/{organisation}/services
GET   /api/v1/organisations/{organisation}/services/{service}
PATCH /api/v1/organisations/{organisation}/services/{service}
```

### Depots

```text
GET   /api/v1/organisations/{organisation}/depots
POST  /api/v1/organisations/{organisation}/depots
GET   /api/v1/organisations/{organisation}/depots/{depot}
PATCH /api/v1/organisations/{organisation}/depots/{depot}
POST  /api/v1/organisations/{organisation}/depots/{depot}/set-primary
POST  /api/v1/organisations/{organisation}/depots/{depot}/deactivate
```

### Service areas

```text
GET   /api/v1/organisations/{organisation}/service-areas
POST  /api/v1/organisations/{organisation}/service-areas
GET   /api/v1/organisations/{organisation}/service-areas/{area}
PATCH /api/v1/organisations/{organisation}/service-areas/{area}
POST  /api/v1/organisations/{organisation}/service-areas/check-coverage
```

### Fleet

```text
GET   /api/v1/organisations/{organisation}/vehicles
POST  /api/v1/organisations/{organisation}/vehicles
GET   /api/v1/organisations/{organisation}/vehicles/{vehicle}
PATCH /api/v1/organisations/{organisation}/vehicles/{vehicle}
POST  /api/v1/organisations/{organisation}/vehicles/{vehicle}/activate
POST  /api/v1/organisations/{organisation}/vehicles/{vehicle}/deactivate
POST  /api/v1/organisations/{organisation}/vehicles/{vehicle}/retire
PUT   /api/v1/organisations/{organisation}/vehicles/{vehicle}/equipment
```

### Workforce

```text
GET   /api/v1/organisations/{organisation}/workforce
POST  /api/v1/organisations/{organisation}/workforce
GET   /api/v1/organisations/{organisation}/workforce/{member}
PATCH /api/v1/organisations/{organisation}/workforce/{member}
```

Provide appropriate driver-profile and driver-vehicle authorisation endpoints.

### Availability

Provide resource-specific endpoints for:

- Listing working schedules.
- Creating working schedules.
- Updating working schedules.
- Managing availability exceptions.
- Checking schedule-based availability.

Ensure all resource types are explicitly controlled and authorised.

Do not accept arbitrary Eloquent model names from clients.

### Compliance

Provide authorised endpoints for:

- Listing document types.
- Listing compliance documents.
- Uploading documents.
- Viewing metadata.
- Secure downloading.
- Replacing documents.
- Reviewing documents.
- Checking compliance eligibility.

Use appropriate multipart upload handling.

### API standards

- Use API Resources.
- Use consistent validation and conflict responses.
- Paginate potentially large collections.
- Support documented filters and search where useful.
- Avoid unbounded list queries.
- Prevent N+1 queries.
- Scope all nested resources.
- Validate sorting parameters.
- Update OpenAPI for every implemented endpoint.

Do not document fictitious unimplemented functionality as operational.

## 22. Frontend implementation

Extend the existing Next.js application.

Reuse Phase 02 authentication, organisation selection, navigation and permission-aware layouts.

Create functional management interfaces for:

### Services

- Available service catalogue.
- Enabled organisation services.
- Service configuration.
- Eligible vehicle types.

### Depots

- Depot listing.
- Create and edit forms.
- Primary depot management.
- Depot status.

### Service areas

- Coverage listing.
- Radius configuration.
- Postcode coverage.
- Polygon configuration where implemented.
- Coverage verification form.

A paid mapping UI is not mandatory.

Use a simple functional configuration interface if necessary.

### Fleet

- Vehicle listing.
- Vehicle details.
- Vehicle registration.
- Capacity configuration.
- Equipment configuration.
- Operational status.
- Vehicle unavailable periods.
- Compliance document summary.

### Workforce

- Workforce listing.
- Driver profiles.
- Loading assistant profiles.
- Membership association.
- Vehicle authorisations.
- Operational status.
- Working schedules.

### Availability

- Weekly working schedule editor.
- Availability exceptions.
- Holiday and maintenance periods.
- Availability lookup.

A complex drag-and-drop scheduling calendar is not required.

### Compliance

- Document listing.
- Secure upload.
- Expiry indicators.
- Verification status.
- Replacement workflow.
- Restricted review interface.

### Frontend standards

- TypeScript strict mode.
- Existing design conventions.
- Reusable components where justified.
- Responsive layouts.
- Accessible form controls.
- Loading and empty states.
- Validation errors.
- Permission-aware actions.
- Business conflict handling.
- Consistent API client usage.

Avoid adding an independent frontend application.

Do not redesign the existing Phase 02 screens.

Do not invest heavily in dashboard visual polish during this phase.

## 23. Development data

Create idempotent development-only seeders demonstrating a realistic Preston-based transport operator.

Example configuration:

Organisation:

- Existing development transport organisation.

Depots:

- Preston operating base.
- Optional secondary Lancashire base.

Services:

- Man with a van.
- Furniture delivery.
- Student removals.
- Small house removals.
- Appliance delivery.

Vehicles:

- One medium van.
- One large van.
- One Luton van.

Workforce:

- Two drivers.
- One additional loading assistant.
- One company owner who may also act as a driver.

Availability:

- Configurable weekday and weekend schedules.
- One driver holiday.
- One vehicle maintenance period.

Compliance:

- Example verified document metadata.
- Example expiring document metadata.
- Example missing requirement.

Use fictional development data and clearly labelled illustrative capacity measurements.

Do not use real personal documents.

Do not seed false compliance records in production.

Create a second organisation for tenant-isolation testing.

Do not automatically overwrite existing user-generated development records.

## 24. Automated testing

Use Pest and actual PostgreSQL/PostGIS integration tests.

### Services

Test:

- Platform service catalogue.
- Organisation service enablement.
- Service configuration validation.
- Disabled service restrictions.
- Vehicle type associations.
- Cross-tenant resource references.

### Depots

Test:

- Depot creation.
- Profile updates.
- Coordinate validation.
- Primary depot assignment.
- Concurrent primary depot changes.
- Inactive depot restrictions.
- Tenant isolation.

### Geography

Test:

- Radius queries.
- Polygon queries.
- Boundary handling.
- Invalid geometry.
- Postcode coverage.
- Collection and delivery distinctions.
- Spatial index configuration where appropriate.

### Fleet

Test:

- Vehicle registration.
- Registration normalisation.
- Duplicate registration handling.
- Valid capacity configuration.
- Invalid measurements.
- Equipment assignment.
- Status transitions.
- Cross-tenant depot assignment.
- Retired vehicle restrictions.

### Workforce

Test:

- Driver profile creation.
- Workforce capabilities.
- Membership ownership.
- Suspended membership restrictions.
- Driver vehicle authorisation.
- Invalid vehicle associations.
- Operational status transitions.

### Availability

Test:

- Regular working schedules.
- Outside working hours.
- Multiple intervals.
- Overnight working.
- Holidays.
- Maintenance.
- Additional availability.
- Exception precedence.
- Adjacent intervals.
- Daylight-saving transitions.
- Invalid intervals.
- Inactive resources.

### Compliance

Test:

- Authorised document upload.
- Invalid file rejection.
- Cross-tenant document access.
- Restricted document downloads.
- Document approval and rejection.
- Expired documents.
- Superseded documents.
- Missing requirements.
- Duplicate reminder prevention.
- Reminder processing.
- Sensitive data protection.

### Eligibility

Test:

- Eligible organisation.
- Suspended organisation.
- Disabled service.
- Missing coverage.
- Ineligible driver.
- Inactive vehicle.
- Missing required documents.
- Expired documents.
- Unavailable resource.
- Invalid driver-to-vehicle association.
- Structured rejection reasons.

### Mandatory security testing

For every tenant-owned write endpoint:

- Use two organisations.
- Authenticate as Organisation A.
- Attempt to mutate Organisation B's resource.
- Verify rejection.
- Verify the target database state remains unchanged.

Test nested resource identifiers.

Verify that platform-only catalogue operations cannot be performed by organisation administrators.

Verify restricted compliance-document permissions.

Do not count unimplemented routes as evidence of security.

Use genuine concurrency tests where enforcing database invariants requires them.

## 25. Browser testing

Extend the existing Playwright suite.

Minimum critical workflow:

1. Authenticate as an organisation owner.
2. Open organisation settings.
3. Enable transport services.
4. Create a depot.
5. Configure geographical coverage.
6. Register a vehicle.
7. Configure vehicle dimensions and equipment.
8. Create a driver workforce profile.
9. Authorise the driver for a vehicle.
10. Configure working hours.
11. Record an unavailable period.
12. Upload an allowed test compliance document.
13. Verify operational eligibility.
14. Switch organisations.
15. Confirm private operational data remains isolated.

Use real browser authentication and the Docker-backed APIs.

Do not mock all operational APIs.

Verify permissions using at least an owner and a restricted member.

## 26. Performance considerations

Design for organisations containing hundreds or thousands of operational resources.

Use:

- Appropriate composite indexes.
- Spatial indexes.
- Pagination.
- Efficient eager loading.
- Explicit query scopes.
- Bounded geographical queries.
- Focused eligibility queries.

Review common queries using PostgreSQL EXPLAIN where practical.

Avoid retrieving every vehicle or driver into PHP to perform geographical filtering.

Let PostgreSQL and PostGIS handle suitable filtering operations.

Do not prematurely introduce Elasticsearch, external search infrastructure or excessive caching.

Document expected query patterns for future dispatch.

## 27. Documentation and architecture decisions

Create or update:

```text
docs/architecture/transport-operations.md
docs/architecture/service-catalogue.md
docs/architecture/geographical-coverage.md
docs/architecture/fleet-management.md
docs/architecture/workforce-management.md
docs/architecture/availability-model.md
docs/architecture/compliance-management.md
docs/architecture/domain-boundaries.md
docs/engineering/permission-matrix.md
docs/phases/phase-03-transport-operations.md
docs/phases/phase-03-acceptance.md
```

Update the existing OpenAPI specification.

Use existing documentation naming conventions.

Create ADRs for significant new decisions, including:

- Global catalogues versus organisation-specific configuration.
- PostGIS coverage modelling.
- Operational workforce versus authentication identity.
- Vehicle capacity representation.
- Recurring schedules and availability exceptions.
- Compliance eligibility and private document storage.

Use the next available ADR identifiers.

Explain:

- Context.
- Decision.
- Alternatives.
- Advantages.
- Disadvantages.
- Consequences.
- Conditions for revisiting the decision.

Update AGENTS.md with verified new operational conventions.

Document how Phase 04 will consume:

- Transport service configuration.
- Vehicle categories and capacity.
- Workforce requirements.
- Geographical coverage.
- Operational eligibility.

Document how Phase 05 will extend schedule-based availability with actual reservations.

## 28. Implementation sequence

Complete the phase in the following internal stages.

### Stage 03A — Catalogues and depots

Implement transport services, organisation services, vehicle types, equipment types and depots.

### Stage 03B — Geography

Implement service areas, PostGIS coverage queries and coverage verification.

### Stage 03C — Fleet

Implement vehicles, dimensions, payload, equipment and operational status.

### Stage 03D — Workforce

Implement workforce profiles, drivers, assistants and driver-vehicle authorisation.

### Stage 03E — Availability

Implement recurring schedules, exceptions and availability queries.

### Stage 03F — Compliance

Implement compliance configuration, private documents, review, expiry and reminders.

### Stage 03G — Eligibility and frontend completion

Complete operational eligibility contracts and all functional management interfaces.

### Stage 03H — Verification

Run the complete backend, frontend, browser, security and infrastructure verification suite.

Update the acceptance checklist after each stage.

Continue through all stages without requiring approval for routine decisions.

Do not stop merely because the initial CRUD implementation is working.

## 29. Full verification suite

Execute the existing documented project commands for:

- Docker Compose configuration validation.
- Container health.
- API health and readiness.
- Database migrations.
- PostgreSQL/PostGIS verification.
- Redis verification.
- Horizon processing.
- Scheduler execution.
- Mailpit delivery.
- Development seeder verification.
- Complete Pest suite.
- Laravel Pint.
- Larastan.
- Composer validation.
- TypeScript checks.
- ESLint.
- Vitest.
- Playwright.
- Frontend production build.
- OpenAPI validation where supported.
- Git diff checks.

Use isolated test databases.

Do not destroy development data.

Fix legitimate failures.

Do not weaken existing Phase 02 tests or security controls.

Record actual commands, exit codes, test counts, assertion counts and remaining blockers.

Do not claim skipped or unrun checks passed.

Remote GitHub Actions execution must be reported accurately.

## 30. Phase 03 acceptance criteria

Phase 03 is complete only when:

- Phase 02 mandatory requirements remain satisfied.
- Organisation owners can configure transport services.
- Platform catalogues are functional.
- Organisations can manage multiple depots.
- Primary depot integrity is enforced.
- Geographical coverage queries work using PostGIS.
- Collection and delivery coverage are distinct.
- Vehicles can be registered and managed.
- Vehicle capacities and equipment can be configured.
- Driver profiles are linked securely to memberships.
- Additional loading assistants are supported.
- Driver-to-vehicle authorisation works.
- Recurring schedules work.
- Availability exceptions work.
- UK timezone and daylight-saving handling are verified.
- Compliance documents can be managed securely.
- Configured document expiry affects eligibility.
- Expiry reminders are processed reliably.
- Operational eligibility returns meaningful rejection reasons.
- All operational interfaces are functional.
- Tenant isolation is verified.
- RBAC is enforced.
- Significant mutations are audited.
- Backend and frontend tests pass.
- Critical browser workflows pass.
- Static analysis and formatting pass.
- Documentation and OpenAPI are current.
- No unrelated future-phase functionality has been introduced.

If a mandatory criterion cannot be verified, mark it incomplete and report the actual blocker.

## 31. Git workflow

Preserve existing user changes.

Keep Phase 03 changes within scope.

If Phase 02 remediation was required, commit it separately where practical and consistent with existing workflow.

Review all changed files.

Confirm secrets and local environment files are excluded.

Create a coherent Phase 03 commit only after successful mandatory verification.

Suggested commit message:

`feat: implement Vanora transport operations and resource eligibility`

Do not push to a remote repository without authorisation.

## 32. Final implementation report

Provide an evidence-based report containing:

1. Executive summary.
2. Phase 02 prerequisite verification.
3. Phase 03 completion status.
4. Architecture decisions and reasons.
5. Implemented operational capabilities.
6. Database schema and relationships.
7. PostGIS implementation.
8. Vehicle capacity implementation.
9. Workforce and driver authorisation model.
10. Availability and timezone implementation.
11. Compliance and document security.
12. Resource eligibility contract.
13. Implemented API endpoints.
14. Implemented frontend routes.
15. Development data and local access instructions.
16. Tenant isolation results.
17. Backend tests and assertions.
18. Frontend tests.
19. Browser tests.
20. Static-analysis and formatting results.
21. Infrastructure verification.
22. Acceptance checklist completion.
23. Known limitations.
24. Remaining production launch blockers.
25. Files created or modified.
26. Git commit identifier.
27. GO or NO-GO recommendation for Phase 04.

Explain the significant engineering decisions and trade-offs without repeating the entire PRD.

Begin immediately with repository inspection and Phase 02 prerequisite verification.

Implement the complete Phase 03 scope.

Stop after Phase 03.

Do not implement inventory, pricing, quotations, bookings or dispatch until explicitly instructed.