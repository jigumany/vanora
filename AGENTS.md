# Instructions for future agents

## Product and phase
Vanora is a multi-tenant UK logistics SaaS and transport marketplace. Work only within the explicitly approved phase. Phase 01 supplies infrastructure and application foundations; do not start Phase 02 automatically.

Phase 02 establishes global identity, organisation membership tenancy and access control. Its current status is in `docs/phases/phase-02-identity-tenancy.md`. Do not begin Phase 03 while Phase 02 acceptance items remain incomplete.

Phase 02 passed its mandatory acceptance gates on 2026-12-09. The user explicitly authorised Phase 03 after that closure; follow `docs/phases/phase-03-specification.md` and its requirements ledger. This is not production deployment approval. Preserve the production platform lockout until real per-session MFA and recovery are implemented; an enrollment timestamp is insufficient.

## Repository structure
- `apps/api`: Laravel API, standard Laravel framework directories, future real capabilities under `app/Domains`.
- `apps/web`: the single Next.js App Router application.
- `packages`: shared packages only when a concrete need exists.
- `infrastructure`: Docker images and scripts.
- `docs`: product, architecture, ADR, API, engineering and phase records.

Phase 02 uses `app/Domains/AccessControl` for immutable request tenant context and `app/Domains/Organisations` for real organisation use cases. Keep tenant queries explicitly membership-scoped. Do not rely on public ULIDs or global scopes as authorization.

## Working rules
1. Read this file and relevant ADRs before changing implementation.
2. Inspect existing code and Git state first; change only what is needed.
3. Keep Laravel controllers thin. Use Form Requests, Resources and Policies when business endpoints exist. Prefer native Laravel; do not add generic repositories.
4. Add `app/Domains/<Capability>` only with a real capability. Keep business rules testable and out of UI code.
5. Tenant isolation requires explicit context, policies, scoped database operations and constraints. A global Eloquent scope alone is insufficient.
6. Store timestamps in UTC; use integer minor units and explicit currency for future financial values.
7. Use strict TypeScript, typed API boundaries and server-side first-party session authentication. Do not put browser auth tokens in localStorage.
8. Never commit secrets or `.env` files. Follow least privilege and validate external input.
9. Add automated tests for new business rules, run relevant quality checks, update phase docs and report actual results and unresolved issues.
10. Do not perform unrelated refactors or proceed to another phase without explicit approval.

## Phase requirements traceability
Every implementation phase must maintain a requirements traceability checklist from the beginning. Link every mandatory requirement to its implementation and verification evidence, and keep blockers explicit. A phase cannot be marked complete while any mandatory requirement is missing, blocked, or unverified. Update the checklist after each implementation stage and during final handoff.

## Docker commands
Use Docker Compose for runtime dependencies. From PowerShell: `Copy-Item .env.example .env`; `docker compose up -d`; `docker compose stop`; `docker compose build`; `docker compose exec api php artisan <command>`; `docker compose exec api composer <command>`; `docker compose exec api php artisan test`; `docker compose exec web pnpm test`. Do not use destructive volume removal for routine work.

## Definition of done
Scope is implemented, tests and quality checks have run, docs reflect actual behavior, secrets are absent, and the handoff states verification evidence and remaining work. Phase boundaries are mandatory.

## Verified acceptance workflow

Run `./infrastructure/scripts/verify-browser.ps1 -DockerContext desktop-linux` from PowerShell for isolated backend/frontend/build/browser verification. The default uses Docker browsers; optional `-UseInstalledChrome` uses a temporary local Chrome profile without host Node/PHP. The runner restores normal app services in `finally`, never resets `vanora`, and uses dedicated test databases, Redis prefixes, native source snapshot and Next build cache. Do not run it concurrently. Avoid sharing development-generated Next types with production verification. Keep forced PHPUnit process/server environment values synchronized before Laravel boots. Test native CSRF explicitly; Laravel bypasses it in the testing environment.

Fortify automatic routes are disabled; expose auth through the guarded versioned API only. Each sensitive operation has its own rate-limit namespace. Superseded tenant workspace requests must be aborted and stale tenant data must not publish into a different selected organisation.

## Phase 03 operational conventions

Keep global catalogue rows separate from tenant configuration. Public ULIDs and stable catalogue codes identify resources but do not authorise access. All operational nested reads and writes must resolve the active membership context, enforce a resource policy and constrain the query by organisation ID. Use same-tenant composite foreign keys for relationships such as depot, workforce membership and vehicle authorisation.

Geographic API coordinates are longitude then latitude in WGS84. Radius checks use geography metres; polygons use boundary-inclusive PostGIS checks; postcode and outward-code matches are explicit configured coverage, not geographic approximations. Vehicle dimensions are integer millimetres and weights integer grams; catalogue defaults are estimates until a vehicle's actual capacity is verified. Workforce capability is separate from application role, membership status and driving verification. Availability is schedule-based and does not reserve capacity. Compliance files belong on private storage with current permission checks for download.

Do not mark Phase 03 complete until every mandatory row in `docs/phases/phase-03-acceptance.md` has implementation and verification evidence. Preserve the Phase 02 production platform lockout pending real per-session MFA and recovery. Do not start Phase 04 from an incomplete Phase 03 ledger.

## Phase 04 inventory, pricing and quotation conventions

Keep global illustrative inventory catalogue data separate from provider rate configuration. Snapshot item measurements, measurement provenance, handling, access, selected service, route, capacity, labour, rate version, tax policy and terms into the calculation and issued revision. Never mutate an issued quotation or a route snapshot; corrections create a new revision or route record. All pricing uses deterministic integer minor units with documented half-up rounding and explicit currency/tax mode. Guest credentials are hashed, request-scoped, email-verified and excluded from URLs and audit metadata. Acceptance records an agreement and outbox event only; it does not create a booking, payment or reservation. Do not mark Phase 04 complete until every mandatory row in `docs/phases/phase-04-acceptance.md` has implementation and final verification evidence.

## Phase 05 booking and dispatch conventions

Accepted quotations are the only booking commercial source. Keep commercial snapshots and financial history immutable; schedule changes require the customer/provider reschedule workflow. UTC half-open PostgreSQL reservation ranges and explicit tenant/resource constraints are authoritative. Driver access requires the current active allocation and verified driving status. Manual payment entries are external records only; do not add online processing or automated payouts. Preserve Phase 02 production MFA/recovery lockout.

## Phase 06 AI-assisted inventory recognition conventions

Photographs and derivatives belong on private storage and require current customer/guest/provider authorization on every upload, list, preview, and delete. Validate bytes, decoded format, file size, dimensions, and request-level count before processing. Re-encode bounded derivatives asynchronously and keep production images quarantined until malware scanning approves them. Never place image bytes, raw provider output, guest credentials, contact details, or API keys in logs, URLs, or audit metadata. Use a versioned strict provider schema and independently validate provider output. Suggestions are advisory; a human must edit and confirm them. AI estimates never become verified measurements, price, capacity, availability, quotation, booking, reservation, or payment. Enforce idempotency, locked usage/cost budgets, bounded retries, and configured image/result retention. Platform usage endpoints expose aggregates only and require MFA plus specific permissions. Read `docs/architecture/inventory-recognition.md` and ADR-0029–0032. Do not mark Phase 06 complete until `docs/phases/phase-06-acceptance.md` has implementation and final verification evidence for every mandatory row. Preserve production MFA/recovery lockout and do not start Phase 07.
