# CRM V2 visual acceptance

Status: IN PROGRESS — the V2 presentation layer is active at `/app`; the mandatory acceptance matrix is not fully passed.

This checklist records the current local review against `docs/design/vanora-crm-v2.html`. A module is not accepted merely because it renders. The local demo tenant is synthetic and several screens lack representative operational records. The CRM tables and role grants are now present in the local database; this is not a production readiness sign-off.

## Route and prototype mapping

| Live route | Prototype screen | Active implementation | Current visual evidence |
|---|---|---|---|
| `/app` | Overview | `apps/web/src/components/crm-v2/overview.tsx` | `verification-artifacts/crm-v2/live-overview-{1440,1920,768,390}.png` |
| `/app/quotations` | Quotations | `apps/web/src/components/crm-v2/quotations.tsx` | `verification-artifacts/crm-v2/live-quotes-{1440,1920,768,390}.png` |
| `/app/quotations` drawer | New quotation | `apps/web/src/components/crm-v2/new-request.tsx` | `verification-artifacts/crm-v2/live-quote-create-1440.png` |
| `/app/quotations?record=…` | Quotation workspace | `apps/web/src/components/phase04-workspace.tsx`, `apps/web/src/components/crm-v2/quotations.tsx` | `verification-artifacts/crm-v2/live-quote-detail-{1440,1920,768,390}.png` |
| `/app/bookings` | Bookings & dispatch | `apps/web/src/components/phase05-workspace.tsx` | `verification-artifacts/crm-v2/live-bookings-{1440,1920,768,390}.png` |
| `/app/customers` | Customers | `apps/web/src/components/crm-workspace.tsx` | `verification-artifacts/crm-v2/live-customers-{1440,1920,768,390}.png` |
| `/app/invoices` | Invoices | `apps/web/src/components/crm-workspace.tsx` | `verification-artifacts/crm-v2/live-invoices-{1440,1920,768,390}.png` |
| `/app/inbox` | Inbox | `apps/web/src/components/crm-workspace.tsx` | `verification-artifacts/crm-v2/live-inbox-{1440,1920,768,390}.png` |
| `/app/drivers` | Drivers | `apps/web/src/components/operations-workspace.tsx` | `verification-artifacts/crm-v2/live-drivers-{1440,1920,768,390}.png` |
| `/app/vehicles` | Vehicles | `apps/web/src/components/operations-workspace.tsx` | `verification-artifacts/crm-v2/live-fleet-{1440,1920,768,390}.png` |
| `/app/availability` | Availability | `apps/web/src/components/availability-workspace.tsx` | `verification-artifacts/crm-v2/live-availability-{1440,1920,768,390}.png` |
| `/app/services` | Services & areas | `apps/web/src/components/operations-workspace.tsx` | `verification-artifacts/crm-v2/live-services-{1440,1920,768,390}.png` |
| `/app/pricing` | Pricing | `apps/web/src/components/phase04-workspace.tsx` | `verification-artifacts/crm-v2/live-pricing-{1440,1920,768,390}.png` |
| `/app/website` | Website & media | `apps/web/src/components/website-management.tsx` | `verification-artifacts/crm-v2/live-website-{1440,1920,768,390}.png` |
| `/app/settings` | Company settings | `apps/web/src/components/organisation-workspace.tsx` | `verification-artifacts/crm-v2/live-settings-{1440,1920,768,390}.png` |

## Visual matrix

Evidence was captured at 1440, 1920, 768 and 390 CSS pixels for routes the local demo owner can open. Reference captures at the same sizes are in the same ignored local artifact directory under `reference-{screen}-{width}.png`. The browser run checked for document-width overflow, opened a quotation workspace, switched to Photos & Inventory, and downloaded its PDF successfully. No real customer records were used.

| Route | Layout fidelity | Typography fidelity | Component fidelity | Interactive behaviour | Responsive behaviour | Remaining difference / reason | Result |
|---|---|---|---|---|---|---|---|
| Overview | Close composition | Close | Close | Live tenant metrics and navigation | Captured at four widths | Chart is empty for the current data window; realistic operating history is not available in the synthetic tenant. | FAIL |
| Quotations | Close composition | Close | Close | Search/status/date controls, open record, PDF download | Captured at four widths | Current tenant data differs from prototype fixture; no final acceptance with representative fixture. | FAIL |
| New quotation drawer | Drawer structure implemented | Close | Close | Opened in browser; loaded 8 enabled services; mocked submission reached inventory review | Desktop capture only | Browser submission was mocked to avoid writing a synthetic request into the shared tenant. Verify persisted create and follow-up in isolated data. | FAIL |
| Quotation workspace | Dedicated workspace and pricing summary implemented | Close | Close | Detail opened; PDF download passed; inventory tab opened | Captured at four widths | Current local fixtures do not demonstrate all photo, recognition, correction and booking-conversion states. | FAIL |
| Bookings & dispatch | Four persistent lanes, close overall | Close | Close | Board/list and filters render | Captured at four widths | This tenant has no bookings; populated allocations, schedule changes and lifecycle actions remain unverified. | FAIL |
| Customers | CRM table rendered | Close | Close | Customer history opened; contact detail layout captured | Captured at four widths | Synthetic rows do not prove representative history and communication records. | FAIL |
| Invoices | CRM table rendered | Close | Close | Unpaid filter activated | Captured at four widths | No representative invoice lifecycle records exist in the local review tenant. | FAIL |
| Inbox | CRM table rendered | Close | Close | WhatsApp filter activated and disconnected state shown | Captured at four widths | No representative conversation records exist; WhatsApp is correctly marked disconnected. | FAIL |
| Drivers | Register renders | Close | Partial | Profile open path available | Captured at four widths | Current fixture lists tenant users, not representative driver profiles with compliance and allocations. | FAIL |
| Vehicles | Fleet register renders | Close | Partial | Detail and management actions implemented | Captured at four widths | Current fixture and mobile interaction coverage do not prove capacity, compliance and allocation states. | FAIL |
| Availability | Scheduling layout implemented | Close | Close | Date/resource navigation and exceptions render | Captured at four widths | Representative populated schedules and competing resources remain unverified. | FAIL |
| Services & areas | Tabbed configuration replaces long form | Close | Close | Service actions and configuration tabs render | Captured at four widths | Depots, requirements and coverage editing need representative end-to-end fixture review. | FAIL |
| Pricing | Rate cards and pricing controls render | Close | Partial | Pricing screens load | Captured at four widths | No pricing simulation evidence; all commercial rule combinations not verified. | FAIL |
| Website & media | Tabbed settings and preview structure | Close | Partial | Existing save/publish flows retained | Captured at four widths | Media/domain actions and publishing permissions need separately authorized realistic review. | FAIL |
| Company settings | Structured settings tabs | Close | Partial | Profile and membership operations retained | Captured at four widths | Roles, permission and mobile keyboard flows remain unverified. | FAIL |

## Current verification evidence

- `docker compose exec -T web pnpm typecheck` — passed after the current UI changes.
- `docker compose exec -T web pnpm lint` — exited 0; three warnings remain (one unused variable and two internal-navigation warnings).
- `docker compose exec -T web pnpm test` — 11 tests passed.
- `git diff --check` — passed (Git emitted line-ending notices only).
- Focused backend CRM and quotation tests — 25 tests / 126 assertions passed against the isolated `vanora_test` database.
- Browser review — all 13 admin routes loaded after the client permission state settled; each route was captured at 1440, 1920, 768 and 390 CSS pixels. The run opened quotation details and downloaded the PDF, loaded 8 enabled services, exercised a mocked new-request submission into inventory review, opened customer history, activated the unpaid invoice filter, and activated the WhatsApp filter. No new shared tenant record was created.
- Local runtime — `Phase04PermissionsSeeder` and `Phase08CrmPermissionsSeeder` were applied idempotently; pending additive CRM tables migration `2026_12_25_060001_create_crm_workspaces` was applied. No database reset or volume removal was used.

## Blocking work

1. Prepare isolated synthetic records that exercise populated customer, invoice, inbox, booking, driver, fleet and inventory states. Avoid altering the shared demo tenant merely to create screenshots.
2. Finish the per-route reference screenshot comparison and keyboard/mobile review. Convert a matrix row to PASS only when its required operations and representative states have evidence.
3. Verify a persisted quote-request create and follow-up using isolated data. The browser UI check uses a mocked API response to avoid creating a shared tenant record; backend creation/lifecycle behavior is separately covered by the isolated feature suite.
4. Run the repository's full `infrastructure/scripts/verify-browser.ps1 -DockerContext desktop-linux` acceptance workflow after the final changes. The successful checks above are focused frontend and backend checks, not a substitute for that full gate.

This is local frontend acceptance tracking, not production release approval. Public V12, tenant authorization and production MFA/recovery controls remain outside this visual acceptance.
