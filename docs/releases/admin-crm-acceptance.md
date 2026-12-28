# Admin CRM refinement acceptance

Status: **IN PROGRESS — local Phase 08 work only**. This ledger records the enterprise CRM brief and the supplemental instant quotation requirement. It does not reopen completed Phase 04/07 acceptance, authorize Phase 09, remove production security locks, or authorize deployment.

| ID | Requirement | Current implementation / evidence | Status | Next evidence needed |
|---|---|---|---|---|
| A01 | Shared admin shell and design system | `EnterpriseShell`, `enterprise.css`; this design-system document. Navigation is grouped by business task and limited-role access is explained. | PARTIALLY VERIFIED | Desktop screenshot and owner navigation visually checked; mobile and keyboard review still needed |
| A02 | Company navigation and authorization clarity | Shell filters existing links from membership permissions; backend endpoints still enforce permission checks. Overview-only roles now get an explanation. | PARTIALLY VERIFIED | Owner navigation checked in browser; dispatcher, viewer and driver role checks still needed |
| A03 | Platform administration | `/platform` and permission-filtered platform console sections exist. | IMPLEMENTED — UNVERIFIED | Role journeys, browser evidence and actual-data review |
| A04 | Company overview | `ProviderDashboard` displays request, quotation and booking counts and action queue. The interface now states these counts use up to 100 recent records and are not lifetime totals. | NEEDS CHANGE | Replace sample-limited counts with tenant-scoped server aggregates and verify against records |
| A05 | Organisation setup and settings | Organisation registration, profile, verification and team settings exist; the current new-organisation form is short and settings are split across several interfaces. | NEEDS REVIEW | Resume/setup journey and owner/admin browser workflow |
| A06 | Quotation management | Phase 04 provider workspace supports request review, inventory, calculation, manual adjustment, issue, revision and withdrawal. | IMPLEMENTED — NEEDS UX REVIEW | Browser review of list, detail, lifecycle labels and available actions |
| A07 | Automated instant quotation | Public journey creates a guest request; provider workspace currently creates/calculates/issues quotation revisions. No public instant-price result is established by the current customer journey. | BLOCKED | Confirm Preston rates, tax treatment, vehicle capacity, labour, service limits and route provider; then design an eligible backend-authoritative flow with customer-visible exceptions |
| A08 | Booking and dispatch | Phase 05 workspace supports booking, schedule, allocation, candidate lookup, payment records and change orders. Some actions use browser prompts and IDs. | NEEDS UX REVIEW | Replace confusing inputs with contextual selectors/dialogues only where supported; browser and concurrency evidence |
| A09 | Invoices and customer CRM | No `/app/invoices` or `/app/customers` workspace route is currently wired in the company shell. | NOT IMPLEMENTED | Determine minimum supported MVP from existing API and product scope before adding routes |
| A10 | Branded documents | Existing customer PDF generation is tenant-aware; actual branded examples and every-page visual inspection are not evidenced in the latest release ledger. | BLOCKED | Generate and inspect approved tenant examples, including historical snapshot behavior |
| A11 | Operational tables, forms and feedback | Existing workspaces have mixed form styles; the quotation editor has extensive inline flows and the booking module uses prompts. | NEEDS REVIEW | Screen-by-screen accessibility and validation review |
| A12 | Security and tenant isolation | Server-side permissions and explicit tenant context remain authoritative; Phase 08 gates are unverified. | BLOCKED | Complete Phase 08 security and browser stages; preserve MFA and publication locks |
| A13 | Regression and release readiness | Phase 08 stages 1–5 passed in the cited run; stage 6 failed and later stages did not run. | BLOCKED | Fix browser failures and rerun all required stages against current source |
| A14 | Production preparation | Existing runbooks and production Compose are present; no live deployment, DNS changes or production credentials are authorized. | BLOCKED | Complete documented local acceptance; owner-supplied external prerequisites; separate deployment authorization |

## Immediate implementation stage

The first focused implementation stage groups existing admin navigation and explains overview-only access without granting permissions. TypeScript, lint and frontend unit checks passed; the signed-in owner view showed the grouped navigation. The next high-value engineering work is to make dashboard metrics complete, then review quotation and booking workflows against their existing domain state machines.

## Commercial pricing gate

Do not activate or expose an invented price. The instant quotation brief requires tenant-confirmed pricing, vehicle/labour capacity, operating limits and routing inputs. Current public journeys submit a request and retain the established provider quotation lifecycle. An automated offer must reuse Laravel's deterministic Phase 04 pricing service and existing quotation snapshots; it must not duplicate pricing in the browser or treat AI measurements as verified.

## Release rule

Update each row only with current implementation and verification evidence. Keep external integration, commercial pilot, local engineering and production deployment statuses separate. This ledger does not override `docs/phases/phase-08-acceptance.md` or `docs/releases/mvp-release-acceptance.md`.
