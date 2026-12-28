# CRM V2 mandatory remediation ledger

Status: IN PROGRESS. This ledger tracks the complete replacement brief received 2026-12-25 against `docs/design/vanora-crm-v2.html`. No mock prototype records are production data. Production gates and tenant authorization remain in force.

## Baseline findings

- The application is the existing Next.js App Router workspace at `/app`, using `EnterpriseShell`, `OrganisationWorkspace`, and tenant-scoped Laravel APIs.
- The prototype source is present at `docs/design/vanora-crm-v2.html`. Chrome's browser policy blocks opening local `file://` pages, so its source is the visual reference. The running application remains available at `http://localhost:3000/app`.
- Existing UI has shared navigation and route aliases, but the shell lacks the prototype's full module grouping. The current Drivers & vehicles page is routed through one `OperationsWorkspace` alongside services, depot, coverage and availability.
- Quotation and booking APIs/workspaces exist. Quotation listing/detail, photos, inventory analysis, pricing, booking lifecycle, dispatch, driver and vehicle APIs must be reused and kept tenant scoped.
- Initial API inventory found no invoice, customer-directory, or conversation/inbox domain/routes. These are not safe to represent as live modules until real tenant-scoped persistence and authorization exist.
- The actual Preston tenant includes development/demo operational data. Do not present prototype numbers or invented commercial records as business performance.

## Acceptance checklist

| Area | Required result | Implementation target | Evidence / status |
|---|---|---|---|
| Shared shell | V2 sidebar hierarchy, icons, search, org selector, breadcrumbs, spacing and responsive states | `enterprise-shell.tsx`, `enterprise.css` | Nav groups supported modules; legacy `/app/fleet` redirects to Vehicles; Customers, Invoices and Inbox routes and icons exist and are permission filtered. Visual acceptance pending. |
| Dashboard | Concise summary, primary actions, 4 principal KPIs, quotation activity, attention panel, upcoming bookings | `provider-dashboard.tsx`, tenant APIs | Four workload KPIs plus recent quotations and upcoming confirmed moves use tenant API data. Counts remain limited to the latest 100 records and are labeled as a sample window. Browser render verified; screenshot/regression pending. |
| Quotations | Dedicated searchable/paginated list, pipeline and readable detail workspace with five tabs; no pricing form on list | `phase04-workspace.tsx`, quotation routes | Pricing setup and lists are separated by route; detail has Summary, Journey, Inventory, Pricing and History tabs, with readable journey/access fields instead of raw JSON. Search currently requests 30 rows; pagination and full visual/workflow acceptance remain pending. |
| Bookings | Board/list, domain-state columns, readable detail workspace and contextual allocation | `phase05-workspace.tsx`, booking routes | List and dispatch views are distinct. Loading, empty, permission/error, success and populated states now have distinct UI; the empty state explains that accepted quotations become bookings. Live browser verified after clearing only the Next.js cache volume and restarting web. Current demo tenant has no booking rows, so populated-state and lifecycle acceptance remain pending. |
| Drivers | Dedicated driver register/profile and compliance/verification capabilities | `operations-workspace.tsx`, `/app/drivers` | Route exists; workforce and driver authorisation forms are gated to Drivers. Compliance/media panels are gated to driver/vehicle routes. Profile UX and screenshot pending. |
| Vehicles | Dedicated fleet register/profile, capacity, equipment, maintenance and media | `operations-workspace.tsx`, `/app/vehicles` | Route exists and `/app/fleet` redirects to it. Vehicle register and vehicle tools are gated to Vehicles. Profile UX and screenshot pending. |
| Services & Areas | Dedicated service, depot and coverage view | `operations-workspace.tsx`, `/app/services` | Route exists; services, depots, coverage and eligibility are gated to Services & Areas. Profile UX and screenshot pending. |
| Availability | Schedule/resource workflow | Existing availability route/component | Exists; V2 comparison pending. |
| Pricing | Rate cards, versions, publishing and preview, separate from quotations | Existing pricing route/component | Exists; V2 usability pending. |
| Company settings | Organised profile, members, verification, billing, compliance and channels | `organisation-workspace.tsx` | Existing stacked settings forms; reorganisation pending. |
| Website & Media | Shared admin design, preserve public V12 | `website-management.tsx` | Existing capability; review pending. |
| Customers, invoices, inbox | Dedicated functional modules backed by tenant-scoped APIs | `CrmWorkspaceController`, `routes/crm.php`, CRM models and `crm-workspace.tsx` | Tenant-scoped read/list/detail, notes/email requests, immutable issued invoice snapshots and protected documents are implemented. CRM feature tests pass. Full populated UI and accessibility acceptance remain pending. |
| Platform | Same design system; keep roles separate | platform shell/console | Existing foundation; visual acceptance pending. |
| Verification | Desktop/mobile screenshots and meaningful workflow checks per module | Browser/Playwright + ledger | Isolated verifier now uses dedicated acceptance databases and passed stages 1–5 once. Playwright reached registration, email verification, organisation creation and MFA, then failed on a stale identity-test page expectation. A second run passed stages 1–2 but stalled in static analysis and was interrupted. Visual acceptance and screenshot export remain incomplete. |

## Current-turn evidence (2026-12-25)

- Web typecheck passed in the running `web` container (`pnpm typecheck`).
- Web lint passed with three pre-existing warnings: unused `coverageStatus` in `public-quote-card.tsx` and two `window.location.assign()` warnings in `browser-api.ts`.
- The browser initially kept serving the old bookings render after restart. Clearing the contents of the dedicated `web_next` cache volume and restarting only `web` rebuilt the current source; no application or customer data was changed.
- Live `/app/bookings` then showed “No bookings yet” with explanatory text and the active tenant selector. Live `/app` showed tenant-scoped workload counts, quotation activity, attention items and upcoming moves.
- The existing `cz-shortcut-listen` hydration warning remains attributable to the browser extension mutation recorded in the web logs; no application hydration mismatch was established.
- No 1440/1920/768/390 screenshot set was exported in this turn. The overall V2 visual and workflow acceptance remains open.

## Complete replacement acceptance matrix (2026-12-25)

| Requirement | Target | Status / evidence |
|---|---|---|
| Replace current `/app` presentation with approved prototype; retire only after parity | Existing Next.js application; no second CRM | IN PROGRESS; current app shell extended in place, not a second CRM. Prototype direct browser opening is blocked by local-file policy. |
| Design system and grouped permission-aware company navigation | Existing tenant and permission context | PARTIAL; new grouped routes and icons render; title map includes CRM routes. Full parity/responsive acceptance pending. |
| Quotation list and exact detail tabs: Overview, Photos & Inventory, Calculation, Communications, Activity | Existing Laravel quote, media, inventory and pricing APIs | PARTIAL; readable detail and five existing tabs are present, but labels and workflow do not yet satisfy exact V2 contract. |
| Booking/dispatch board and contextual booking detail | Existing booking/dispatch engine | IN PROGRESS; board/list exist; combined record context needs work. |
| Tenant-scoped customer listing/detail, reusing existing identity and records | Quote request, booking and identity records | IMPLEMENTED in CRM API and UI; verified by focused tenant-isolation feature test. Full UI acceptance pending. |
| Immutable invoice snapshots, booking relationship, actual balances and protected document | Booking snapshots and immutable financial entries | IMPLEMENTED for issuance from accepted booking, immutable snapshot, protected PDF and actual balances. Focused idempotency test passes; full finance/browser acceptance pending. |
| Persisted conversations, messages, drafts, notes, read/delivery states | Existing outbox and tenant access control | PARTIAL; customer conversations/read markers and internal notes are tenant scoped; email uses outbox and only marks sent after transport returns. Draft/WhatsApp and full provider delivery state are not implemented. |
| Functional dedicated modules for required operational/setup areas | Existing domain APIs | PARTIAL; most routes/screens exist; full workflow and visual acceptance remain open. |
| Accurate dashboard aggregates | Tenant-scoped aggregate APIs | PARTIAL; tenant-scoped aggregates are implemented and live overview rendered; some lists are bounded and labeled as samples. |
| Safe, idempotent local/isolated synthetic demonstration workflow | Existing operations, isolated environment | NOT IMPLEMENTED; never overwrite data or run in production. No fabricated AI or finance outcomes. |
| Desktop/mobile comparison and rendered evidence for every module | Prototype and running `/app` | BLOCKED; direct prototype browser render is blocked by local-file policy; no full-brief screenshots captured. |
| API, tenant, media, finance, outbox and browser verification | Existing acceptance suites and isolated verifier | Latest isolated backend: 216 tests / 1,271 assertions; security: 51 tests / 353 assertions; Larastan (321 files), Pint (475 files), Composer validation/audit, frontend TypeScript, Vitest (11), and Next production build passed. ESLint has 0 errors and 3 warnings. Focused operations Playwright still fails on the platform organisation list being empty. Encrypted isolated restore remains failing; see current findings below. |
| Commit only verified requested changes | Worktree contains unrelated and prior edits | NOT DONE; establish a safe staging boundary before commit. |

## Work log

- 2026-12-24: Read repository and web instructions, design-system tokens, current CRM V2 ledger, route inventory and prototype source. Verified the live app route in Chrome. Local prototype browser navigation was blocked by browser policy; no workaround was attempted. Began module remediation after recording the concrete backend gaps above.
- 2026-12-24: Split current navigation and operations module rendering in place; added Drivers, Vehicles and Services & Areas routes; routed legacy `/app/fleet` to `/app/vehicles`; separated pricing from quotation data loading and forms; replaced raw quotation snapshot JSON with readable five-tab quote details; reshaped overview to four principal workload KPIs plus recent quotation and upcoming move panels; added dispatch state lanes alongside list view. Restarted web and verified the new shell, overview, vehicle route, quote detail tabs and legacy fleet redirect in Chrome. TypeScript and focused ESLint pass; one pre-existing Next navigation warning remains. Full CRM acceptance remains open, including customers/invoices/inbox backend capabilities, quote pagination, richer booking detail, settings, visual evidence and workflow regression checks.
- 2026-12-25: Read the complete CRM V2 replacement brief and recorded its end-to-end acceptance requirements. Confirmed the current backend uses tenant-scoped quotation and booking APIs, immutable booking financial entries, explicit permission checks and an outbox. Docker daemon was unavailable at this check; no restart/build/runtime mutation was attempted.
- 2026-12-25: Implemented the initial tenant-scoped CRM API and UI surfaces for customer history, invoices and inbox; introduced invoice/conversation persistence and permission definitions. Added overview aggregates and replaced raw quotation snapshot JSON with readable journey/access fields. CRM focused feature tests passed (6/34); frontend unit tests passed (11), lint reported 0 errors and 7 warnings, TypeScript passed, and isolated Next production build completed. Restarted only the web service and confirmed `/app` rendered. Full Laravel suite completed with 209 passing and 5 failures; four involve fixed fixture uniqueness collisions in concurrency tests, and the super-admin audit-count test found 17 rows instead of 1. Root cause of the audit count is not yet established. No database seeding was run against the live development tenant. Complete design parity, module workflows, populated state, responsive evidence and isolated browser acceptance remain open; this ledger remains IN PROGRESS.
- 2026-12-25: Repaired isolated acceptance setup so it snapshots source into a dedicated Compose project with separate `vanora_test` and `vanora_e2e` databases, isolated Redis/queues, identity checks and non-destructive teardown. Two full backend runs passed (216 tests / 1,271 assertions each). One verifier run also passed Pint (475 files), Larastan (321 files), Composer validation/audit, frontend typecheck, Vitest (11 tests), lint (0 errors, 7 warnings), and production build (40 static routes). The Playwright runner exposed an API URL-signature defect: `production.conf` forced HTTPS and dropped the incoming host port. Forwarded FastCGI host/scheme handling was corrected; subsequent logs showed email verification succeeding with HTTP 302. The first browser workflow then reached organisation creation and MFA but failed because the test expected the removed Organisation profile view at `/app`; the test was updated to expect Business overview and visit Company settings for the owner-leave check. A second isolated run passed Stage 1 and Stage 2, then emitted no progress during Larastan; Docker CLI health commands also stalled, so that run was interrupted. No development data or volumes were targeted. Full Playwright, remaining security/build/restore stages, desktop/mobile screenshot evidence, route-by-route visual acceptance and a safe CRM-only commit are still outstanding. Status remains IN PROGRESS; no GO recommendation is supported.

### Final acceptance recovery checkpoint (2026-12-25)

| Stage | Latest evidence | Result |
|---|---|---|
| Docker and normal application stack | `docker compose up -d` and `docker compose ps`; normal `vanora-*` services are running and API, ClamAV, Mailpit, Nginx, Postgres, Redis and Web report healthy | PASS |
| Isolated source/database provisioning | `phase08-acceptance-20261225-014533.log`; separate `vanora-crm-acceptance` project and `vanora_test`/`vanora_e2e` databases | PASS |
| Backend regression | `phase08-acceptance-20261225-015130.log` | PASS, 216 tests / 1,271 assertions |
| Backend static analysis and formatting | `phase08-acceptance-20261225-015314.log` | PASS, Pint 475 files, Larastan 321 files, Composer validation and audit clean |
| Frontend | `phase08-acceptance-20261225-014642.log` | PASS, typecheck, Vitest 11 tests, dependency audit; 0 lint errors and 3 warnings |
| Production build | `phase08-acceptance-20261225-014739.log` | PASS, Next build generated 40 routes |
| Focused operations browser flow | `phase08-acceptance-20261225-014806.log` | FAIL. Owner setup, resource configuration, upload/clean scan, owner submission, and platform compliance-document API review succeeded. Platform UI organisation selector remained empty, so organisation approval and later workflow steps did not run. This is not a complete Playwright pass. |
| Visual acceptance | No current `crm-*.png` evidence; no desktop/mobile route-by-route comparison recorded | NOT RUN |
| Security | `phase08-acceptance-20261225-015419.log` | PASS, 51 tests / 353 assertions |
| Encrypted backup/restore | `phase08-acceptance-20261225-015451.log` | FAIL. First, media archival assumed a missing `storage/app/public`; after correcting that assumption, the isolated PostGIS restore still fails while restoring extension metadata. No normal database was targeted. |
| Repository hygiene and CRM-only commit | `phase08-acceptance-20261225-015916.log`; `git diff --check` passes, but the hygiene guard flags the tracked `docs/operations/local-demo-access.md` by filename. Worktree has 136 changed paths spanning CRM, public website, auth, deployment, tests and docs; no staged changes were present. | BLOCKED; no commit created |

Three lint warnings remain: `apps/web/src/components/public-quote-card.tsx:52` (`coverageStatus`, unused public-site value), and `apps/web/src/lib/browser-api.ts:29,31` (hard reload on session/MFA boundary; the API helper cannot use the component router). They do not fail lint, but remain recorded rather than suppressed.

**Decision: NO-GO.** Browser acceptance is not complete, the platform list failure is unresolved, encrypted restore has not passed, and module-by-module desktop/mobile visual evidence is absent. The previous rows describing full screenshot and populated-module acceptance remain open; there is no completion commit.
