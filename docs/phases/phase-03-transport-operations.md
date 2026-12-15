# Phase 03 — Transport operations

**Status: in progress.** The requirements and verified evidence are in [phase-03-acceptance.md](phase-03-acceptance.md). This record must not be read as Phase 04 approval.

## Architecture

Phase 03 extends the Phase 02 membership-based tenant boundary. Global catalogues are configurable platform data. Organisation services and operational resources belong to the tenant. Controllers use Form Requests, Resources, policies and focused domain actions; Eloquent remains the persistence layer. Significant writes and audit records share transactions. Production platform administration remains locked pending real per-session MFA and recovery.

The operational graph currently includes `transport_services`, `organisation_services` and eligible vehicle-type associations; `depots` and `service_areas`; `vehicles` and equipment; `workforce_profiles` and driver vehicle authorisations; working intervals and availability exceptions; compliance document types and records. `organisation_id` is the tenant key. Composite foreign keys are used where a child references another tenant-owned resource. Catalogue entries and referenced operational resources are disabled or retired instead of destructively deleted.

Geographical coverage uses WGS84 PostGIS points and polygons, geography distance in metres, explicit postcode/outward-code matching and separate collection/delivery checks. Actual vehicle dimensions are integer millimetres and weights integer grams. Weekly schedules are local-time rules; exceptions are UTC instants. Availability remains schedule-based and cannot guarantee that a booking slot is unreserved.

## Future consumers

Phase 04 may consume enabled service options, verified vehicle dimensions and payload, crew requirements, coverage results, and operational eligibility. It must not duplicate the domain checks. Phase 05 should add reservation conflict checks to the availability contract before claiming bookable capacity. Neither future phase is implemented by this record.

## API and operator interfaces

Versioned routes under `/api/v1` expose tenant service configuration, depots, coverage, vehicles, equipment, workforce, driver authorisations, recurring schedules, exceptions, availability and operational eligibility. Compliance routes cover requirements, private uploads, metadata, replacement, review and permission-checked download. Platform catalogues use granular catalogue permissions; production platform writes remain fail-closed behind the Phase 02 MFA gate.

The Next.js organisation workspace provides service, depot, coverage, fleet, workforce, schedule, exception, compliance and eligibility forms. Platform administrators can edit service, vehicle, equipment and compliance catalogues. These are functional management screens; coverage uses direct postcode/polygon configuration and does not depend on a paid map service.

The opt-in Preston demo seeder is environment- and flag-guarded, creates only fictional records, and does not overwrite existing operator-edited identities or depots. Local/test-only PDF fixtures are labelled fictional. Production document uploads return 503 until a malware scanning service is configured.

## Acceptance evidence

See [phase-03-acceptance.md](phase-03-acceptance.md) for requirement-to-source/test traceability and the final command results. Phase completion and the Phase 04 recommendation are recorded there only after the sequential project verification workflow finishes. Production readiness remains separate from Phase 03 functional acceptance because real privileged MFA/recovery and malware scanning are outstanding platform controls.
