# Phase 04 requirements traceability

Status: COMPLETE — guest quote access and booking-time email verification were reverified on 2026-12-30. Phase 03 closed at `b62e300`. This is not production deployment approval.

This ledger is the execution queue and acceptance record. Requirements may only be marked verified after their implementation and evidence pass. Production MFA/recovery, malware scanning, and live routing credentials remain governed by the existing launch restrictions; deterministic routing fixtures are required for local acceptance.

| ID | Mandatory requirement | Implementation | Tests / evidence | Status / blocker |
| --- | --- | --- | --- | --- |
| P04-CAT | Platform-owned inventory categories, catalogue items and variants; illustrative estimates; enabled-state selection; stable historical snapshots; idempotent 50–80 item seed | `apps/api/app/Models/Inventory*`, `apps/api/app/Http/Controllers/Api/V1/Inventory`, `InventoryCatalogueSeeder` | Isolated workflow: Pest 144 passed (789 assertions); browser Phase 04 passed | Verified |
| P04-REQ | Provider-scoped customer quote requests for guests and authenticated users; selected service, journey, contact, date/window, channel and state | `QuoteRequestController`, `QuoteRequestPolicy`, quote request migrations | Isolated workflow: Pest 144 passed (789 assertions); browser Phase 04 passed | Verified |
| P04-INV | Customer and assisted inventory entry, custom items, variants, quantity, units, measurement source, handling, confirmation and immutable item snapshots | `QuoteRequestController`, `QuoteRequestInventoryController`, `QuoteRequestItem` | Isolated workflow: Pest 144 passed (789 assertions); browser Phase 04 passed | Verified |
| P04-ACC | Structured independent collection/delivery access, prohibited/restricted goods policy, unknown-condition manual review | Quote request validation, `AssessLabour`, `CalculateQuotationDraft` | Isolated workflow: Pest 144 passed (789 assertions); browser Phase 04 passed | Verified |
| P04-GUEST | Cryptographically secure guest access, expiration, quote access using the request credential, email verification before guest booking, rate limits, non-enumeration, secure account conversion path and no token leakage | `ResolveGuestQuoteRequest`, verification/resend/claim controllers, guest APIs | `phase08-acceptance-20261230-140419.log`: backend suite passed (221 tests, 1,308 assertions); Playwright guest quote and booking verification journeys passed | Verified |
| P04-TOTAL | Overflow-safe count, cubic volume, payload, largest/heaviest item, handling, crew and uncertainty calculations | `InventoryTotals` | Isolated workflow: Pest 144 passed (789 assertions), including capacity boundary cases | Verified |
| P04-CAP | Conservative capacity suitability from verified Phase 03 vehicle dimensions, payload, doors, orientation, stackability, equipment and service eligibility; no bin-packing claim | `AssessVehicleCapacity`, `RecommendVehicles`, `AssessLabour`, config/capacity | Isolated workflow: Pest 144 passed (789 assertions); Phase 03 operations browser passed | Verified |
| P04-LAB | Explainable minimum labour from inventory, access and service rules | `AssessLabour`, `CalculateQuotationDraft` | Isolated workflow: Pest 144 passed (789 assertions) | Verified |
| P04-ROUTE | Routing provider contract, deterministic test provider, safe configuration failures/fallbacks and immutable route snapshots | `app/Domains/Routing`, `QuoteRouteSnapshot`, routing configuration | Isolated workflow: Pest 144 passed (789 assertions); deterministic fixture used in browser; live routing credentials remain a production integration blocker | Verified for local contract and fallback behavior; live provider is not production-verified |
| P04-RATE | Tenant-owned draft rate cards and immutable published versions, scoped service/vehicle applicability, effective/retirement lifecycle | `Pricing/RateCardController`, `RateCard*`, DB lifecycle triggers | Isolated workflow: Pest 144 passed (789 assertions); browser rate publication and applicability path passed | Verified |
| P04-PRICE | Fixed, distance, hourly and hybrid deterministic strategies; itemised line calculation; integer minor units; explicit rounding and tax; configurable components/minimums | `CalculatePrice`, `PricingResult`, rate card requests | Isolated workflow: Pest 144 passed (789 assertions) | Verified |
| P04-OVR | Permissioned manual review/adjustments with reason, audit and exact recalculation | `ApplyManualPricingAdjustment`, `RecordManualQuotationPrice`, `ResolveQuotationReview` | Isolated workflow: Pest 144 passed (789 assertions); browser manual review price submission returned 200 and issue/accept path passed | Verified |
| P04-QUOTE | Estimated/fixed/manual quotes, issuance/revisions, exact commercial snapshots, validity, supersession, withdrawal and authoritative expiry | `app/Domains/Quotations`, migrations, expiry command | Isolated workflow: Pest 144 passed (789 assertions); Phase 04 browser lifecycle passed including manual issue | Verified |
| P04-ACCEPT | Fixed issued revision acceptance only; customer ownership or private guest credential; email verification before guest booking; idempotent concurrency-safe acceptance and outbox contract; no booking/payment | `AcceptQuotationRevision`, booking creation and acceptance constraints | `phase08-acceptance-20261230-140419.log`: backend regression suite and Phase 04 browser lifecycle passed, including booking-time email verification | Verified |
| P04-SEC | Strict provider/customer data ownership, tenant query scope, public IDs not credentials, independent permissions, no private rate leakage, token-safe logging/referrers | Middleware, policies, strict requests, tenant-scoped actions and safe resources | Isolated workflow: Pest 144 passed (789 assertions); Phase 02 tenant-security and Phase 03 tenant-isolation browser regressions passed | Verified |
| P04-API | Versioned REST endpoints, Form Requests, Resources, filtering/pagination, conflict semantics, throttles and complete OpenAPI | Routes, controllers, resources and `docs/api/openapi.yaml` | Isolated workflow: Pest 144 passed (789 assertions); API schema checks passed | Verified |
| P04-UI-CAT | Platform inventory categories/items/variants administration | `platform-catalogues.tsx`, platform inventory endpoints | Isolated workflow: frontend build/typecheck/lint passed; browser suite passed | Verified |
| P04-UI-RATE | Provider rate-card editing, backend preview, publish/version history/retirement | `phase04-workspace.tsx`, pricing routes | Isolated workflow: frontend build/typecheck/lint passed; Phase 04 browser rate publication passed | Verified |
| P04-UI-CUST | Responsive guest/customer wizard for journey, inventory, access, review, quote and eligible acceptance/manual enquiry | `/quote`, `/quote/access`, `phase04-workspace.tsx` | Isolated workflow: frontend build/typecheck/lint passed; 9 Vitest tests passed; guest browser lifecycle passed | Verified |
| P04-UI-OPS | Provider quotation list/detail, route/capacity/labour/pricing review, adjustments, issue/revise/withdraw/acceptance status | `phase04-workspace.tsx` | Isolated workflow: frontend build/typecheck/lint passed; Phase 04 provider/customer lifecycle browser passed | Verified |
| P04-DATA | Idempotent Preston demo catalogue, distinct provider rates, requests, issued/expired/accepted examples without overwriting user edits | `InventoryCatalogueSeeder`, `PrestonQuotationSeeder` | Isolated workflow: seeders passed and guarded tests included in Pest 144 (789 assertions) | Verified |
| P04-AUD | Transactional audits for significant inventory, pricing, routing override and quotation changes; outbox only for documented integration events | Existing Phase 02 audit/outbox integration | Isolated workflow: Pest 144 passed (789 assertions), including audit and outbox lifecycle assertions | Verified |
| P04-DOC | Phase traceability, architecture/ADR, API, route/provider contract, calculation and acceptance semantics documented | `docs/architecture`, ADR-0022, OpenAPI and phase docs | Documentation review; full workflow; `git diff --check` clean | Verified |
| P04-PERF | Bounded paginated queries, composite ownership constraints/indexes, cached catalogue, responsive query counts | Migrations, pagination, catalogue cache and bounded seeds | Isolated workflow: Pest 144 passed (789 assertions), including index/constraint and bounded query assertions | Verified |
| P04-REG | Preserve Phase 01–03 behavior and all launch lockouts; isolated tests; no destructive development DB reset | Docker Compose, isolated runner and existing MFA/malware/routing guards | Full isolated workflow passed: Phase 01 identity, Phase 03 operations/tenant isolation, Phase 02 organisation security, Phase 04 quote lifecycle; `vanora` preserved | Verified |

## Final verification record

Command: `./infrastructure/scripts/verify-browser.ps1 -DockerContext desktop-linux -UseInstalledChrome` (PowerShell; completed with exit code 0). The runner performed isolated migrations/seeding and restored normal application services.

- Backend Pest: 144 passed, 789 assertions.
- Pint: 306 files passed.
- PHPStan: no errors across 203 files.
- Frontend TypeScript typecheck: passed.
- Frontend ESLint: passed.
- Vitest: 3 files, 9 tests passed.
- Next.js production build: passed; `/quote` and `/quote/access` included.
- Playwright: 4 suites passed, including Phase 01 identity/CSRF, Phase 03 operations and tenant isolation, Phase 02 organisation security, and Phase 04 provider/guest quotation lifecycle.
- `git diff --check`: clean. No production database reset or volume removal was used.

All mandatory local acceptance rows are verified. Live routing provider credentials are unavailable and remain a production integration blocker; deterministic fixture behavior and safe fallback behavior passed. Production platform lockout remains in effect pending real per-session MFA/recovery. No Phase 05 behavior was started. Do not push.

## Phase boundary

Bookings, reservations, driver/vehicle allocation, marketplace matching/bidding, payments, payouts, live GPS, AI image recognition/provider integration and mobile apps remain out of scope. An accepted quotation is not a booking, payment receipt or scheduled transport. Live routing integration may remain a production blocker if credentials are absent, while local fixture behavior and fail-safe production behavior must still pass.
