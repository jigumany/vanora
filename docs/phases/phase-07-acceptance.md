# Phase 07 requirements traceability

Status: COMPLETE — local-preview commercial MVP accepted on 2026-12-18. Production publication, website-media scanning, Phase 02 platform administration, live external providers and deployment remain locked pending their separate security and launch acceptance.

Scope: Phase 07 only. Phase 08 is out of scope. Preserve production MFA, recovery, malware scanning, live-provider, storage and tenant-security lockouts from prior phases.

| ID | Mandatory requirement | Implementation | Verification evidence | Status / blocker |
| --- | --- | --- | --- | --- |
| P07A | Review existing architecture and map capability to interfaces | Phase 02–06 APIs/domains composed in the shared Next.js app; operator setup and capability mapping in `docs/phases/phase-07-commercial-mvp.md` | Full regression and operator workflow exercised through isolated API/browser suite | Accepted |
| P07B | Shared branded website, verified host tenant resolution, safe preview, tenant cache isolation | `apps/api/app/Domains/Websites`, website routes/controllers, explicit preview hostname mapping, `apps/web/src/lib/website.ts`, host-resolved SSR and same-origin API proxy | API `WebsiteIsolationTest`; Playwright Journey 7 verifies distinct host branding/content; exact host/override and cache invalidation assertions | Accepted |
| P07C | Approved responsive Man with a Van website and extracted original artwork | Prototype-derived public pages in `apps/web/src/app`, responsive styling in `globals.css`, original mascot asset under `apps/web/public` | Playwright Journey 9 checks 360–1920px layouts, mobile navigation and screenshots; Journey 10 checks contrast, keyboard focus, theme preference and mascot load | Accepted |
| P07D | Guest-first API-connected quotation journey using Phase 04/06/05 contracts | Public quote wizard, verified guest access, private inventory recognition/manual confirmation, existing route/pricing/quotation lifecycle | Playwright Journey 1 in `phase04.spec.ts`; Journey 2 and 3 in `phase07-journeys.spec.ts`; API suite includes guest security and inventory analysis contracts | Accepted |
| P07E | Public fleet/vehicle suitability and live availability using existing operational engines | Tenant-authored public fleet cards, verified-capacity gating, configured coverage/service lookup and informational slot checks; no public reservation writes | API `WebsiteIsolationTest` service/fleet/coverage/availability tests; Phase 03 operations browser journey; public availability asserts `reservation_created=false`; PostgreSQL reservation collision test | Accepted |
| P07F | Customer account, quotation, booking, guest access and actual milestone tracking | Customer quotation/booking portal, guest request recovery, secure booking lifecycle and actual fulfilment milestone timeline | Playwright Journey 5 in integrated `phase04.spec.ts` reaches guest recovery, booking progress, completion and secure receipt; API booking lifecycle and authorization suite | Accepted |
| P07G | Provider overview, quotation/booking/dispatch, driver workspace, payments | Provider dashboards, quotation and booking operations, candidate allocation, driver jobs/milestones and external manual payment entry | Playwright Journey 4 in integrated `phase04.spec.ts`; full API booking, dispatch, driver and payment feature coverage | Accepted |
| P07H | Tenant website settings/content, services/fleet media, safe publication and SEO | Tenant-scoped website settings/domains/content/reviews/media APIs and Website Management UI; local previews, safe metadata, robots and sitemap | Playwright Journey 6 in `phase04.spec.ts` and public-site browser checks; API website tenant/security/media/publication-lock tests | Accepted |
| P07I | Existing outbox email, configured WhatsApp/telephone, secure quotation/receipt documents | Transactional quotation/booking mail through outbox; configured contact links; private quotation, booking and confirmed-payment PDF endpoints | Full API `Documents` and mail/outbox tests; integrated browser flow verifies receipt download; unauthorized and cross-tenant document checks | Accepted |
| P07J | Full regression, 10 browser journeys, accessibility/design, Docker, docs and completion commit | Isolated Docker verification runner, browser journey suite, this traceability ledger and operator guide | 2026-12-18 full runner: API 182 tests/1,046 assertions; Pint 425 files; Larastan 296/296; web typecheck, ESLint, Vitest 4 files/11 tests and Next build (24 routes) passed; Playwright 8/8 tests passed. Ten required user journeys are mapped below. | Accepted |

## Evidence and restrictions

- Phase 06 completion commit: `d4554137822ad40f8f93788dfb7594ddfa0fb9e7`.
- Starting branch: `codex/phase-06-ai-inventory`; working tree clean at phase start.
- Approved visual source: `docs/design/man-with-a-van-v12.html` (embedded original WebP mover artwork; prototype contains external photo URLs and local-only photo import/export tools which must not ship).
- No external production credentials or verified business legal/contact/review data are supplied. Never invent them or call real external email/payment/AI services in automated tests.
- Preserve databases and persistent Docker volumes; use isolated verification databases only.

## Stage 07A capability-to-interface map

| Capability | Existing authoritative implementation | Current interface / gap |
| --- | --- | --- |
| Organisation/customer identity and tenancy | Phase 02 users, memberships, scoped contexts, Sanctum | `/login`, `/register`, `/app`; same-origin proxy and host-mapped tenant website |
| Provider/service lookup and guest request | `QuoteProviderController`, `QuoteRequestController`, guest verification/access | Branded quote wizard supports provider discovery and tenant-direct requests |
| Inventory catalogue and private photo recognition | Phase 04/06 APIs and `InventoryRecognition` | Guest photo/manual flow and provider review; private storage and current authorization |
| Route/capacity/pricing/quotation | Phase 03/04 domains and quotation lifecycle | Provider pricing/quotation workspaces, customer quote/acceptance portal |
| Booking/reservation/dispatch/fulfilment/payments | Phase 05 domains and customer/provider/driver endpoints | Customer booking timeline, provider dispatch and driver milestone UI; manual external payments only |
| Mail/outbox | Existing transactional outbox and Laravel mail | Quotation/booking lifecycle messages and local Mailpit verification |
| Website configuration/domains/media/content | `app/Domains/Websites`, website migrations/routes and tenant settings | Website Management, verified domains, approved local-preview media and content controls |
| Public documents | `app/Domains/Documents` | Authorized quotation revision, booking summary and confirmed payment receipt PDFs |

## Required browser journeys and evidence

The 10 required scenarios are covered by 8 Playwright test cases, with the integrated end-to-end case exercising multiple consecutive journeys:

1. AI-assisted guest quotation through verified contact, inventory recognition, provider quotation, booking and fulfilment: `apps/web/e2e/phase04.spec.ts`.
2. Manual-only inventory quotation request and manual inventory confirmation: `apps/web/e2e/phase07-journeys.spec.ts`.
3. AI analysis outage followed by manual inventory recovery: `apps/web/e2e/phase07-journeys.spec.ts`.
4. Provider quotation, scheduling, dispatch, driver completion and manual payment operations: `apps/web/e2e/phase04.spec.ts`.
5. Customer guest recovery and actual booking milestone/receipt tracking: `apps/web/e2e/phase04.spec.ts`.
6. Website settings, service/fleet cards, private media review and local publication: `apps/web/e2e/phase04.spec.ts`.
7. Two independently branded preview hosts with no cross-tenant content: `apps/web/e2e/website.spec.ts`; API host override and cache isolation cases in `WebsiteIsolationTest.php`.
8. Competing reservation creation allows one active resource reservation under PostgreSQL concurrency: `apps/api/tests/Concurrency/PostgresConcurrencyTest.php`; public availability never creates reservations in `WebsiteIsolationTest.php`.
9. Responsive layout, quote navigation and mobile menu at 360, 390, 768, 1024, 1440 and 1920px: `apps/web/e2e/website.spec.ts`.
10. Contrast ratio, mobile/dark preference, keyboard focus and approved original mascot loading: `apps/web/e2e/website.spec.ts`.

## Acceptance limits

- The isolated verification runner uses its dedicated test database and restores normal services. Persistent databases/volumes are retained.
- Website publication and upload approval are local-preview only by default. Production publication and production media remain disabled until real DNS/business review and malware scanning gates are accepted.
- Platform administration remains under the Phase 02 MFA/recovery lockout. No live email, payment, AI or routing credentials are required or used by automated verification.
- Phase 08 has not been started.
