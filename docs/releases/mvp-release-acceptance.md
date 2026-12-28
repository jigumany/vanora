# Vanora commercial MVP release acceptance

Status: **NO-GO**. Local source, backend and frontend build gates passed on 2026-12-23; isolated browser acceptance failed and later release gates did not run. This ledger does not authorize production deployment.

## P0 launch gates

| Gate | Requirement | Status | Evidence / remaining work |
|---|---|---|---|
| G01 | Approved V12 website fidelity | BLOCKED | Source includes the approved brand direction and fleet image, but no same-viewport visual comparison against `docs/design/man-with-a-van-v12.html` was completed in this run. |
| G02 | Responsive public website | BLOCKED | Playwright stage 6 failed; mobile and responsive workflow needs a clean pass. Local root and redacted fleet image returned HTTP 200 after the web restart. |
| G03 | Enterprise CRM usability | BLOCKED | The signed-in owner quotation view was reviewed and showed the new grouped navigation; the overview metric cap is now explicit. Full workflow, mobile, keyboard, invoice and customer-module acceptance remains open in `docs/releases/admin-crm-acceptance.md`. |
| G04 | Customer authentication | BLOCKED | Browser identity flow failed after logout due to an obsolete expected status/redirect assertion. Backend regression stage passed. |
| G05 | Provider and administrator authentication | BLOCKED | MFA browser scenarios failed; retain production MFA controls. Fix and pass the isolated challenge, recovery and role workflows. |
| G06 | Tenant isolation | BLOCKED | Backend regression passed (209 tests, 1,228 assertions), but the full browser tenant-host workflow did not pass. |
| G07 | Quotation generation | BLOCKED | Backend tests passed; public browser quote journeys did not complete successfully. |
| G08 | Booking creation | BLOCKED | Backend regressions passed; full browser transaction acceptance remains unverified. |
| G09 | Driver allocation | BLOCKED | Browser regression suite did not pass; no current release-image evidence. |
| G10 | Job lifecycle | BLOCKED | Browser regression suite did not pass; no current release-image evidence. |
| G11 | Branded document generation | BLOCKED | Backend suite passed, but generated document inspection/evidence was not produced. |
| G12 | Transactional email | BLOCKED | Isolated Mailpit received verification messages, but complete end-to-end email workflows did not pass. Production sender/domain is not configured or verified. |
| G13 | Custom domain configuration | BLOCKED | Local host routing was exercised by the browser suite, which failed overall. Production domain ownership, DNS and TLS remain external prerequisites. |
| G14 | Production security controls | BLOCKED | Backend security/MFA tests passed as part of stage 2; stage 7 security acceptance and production controls were not run. |
| G15 | SEO readiness | BLOCKED | No complete release audit. Preview `robots.txt` and sitemap checks were part of the failed browser stage. |
| G16 | Production application builds | BLOCKED | Frontend production build passed (stage 5); production container image builds were after the failed browser gate and did not run. |
| G17 | Infrastructure health | BLOCKED | Stage 1 readiness and local services passed; production environment health is not available to verify. |
| G18 | Backup and restore | BLOCKED | Encrypted restore stage did not run; off-site backup and recovery approval remain external. No Docker volumes were removed. |
| G19 | Regression suite | BLOCKED | Backend and frontend checks passed; full Playwright browser workflow failed in stage 6. |
| G20 | Deployment documentation and rollback | BLOCKED | Existing deployment/runbook docs exist; fresh-VPS procedure and rollback were not executed or fully reviewed in this run. |
| G21 | Required operational and compliance approvals | BLOCKED | Business, legal, domain, sender, hosting, backup and operational approvals are not evidenced in the workspace. |
| G22 | Eligible customer requests receive a Laravel-calculated instant quotation without routine staff pricing | BLOCKED | The current public journey submits a request and the provider workspace creates, calculates and issues quotation revisions. No public instant-price result is implemented. Confirm tenant commercial rates, route service, capacity, labour and operating limits before exposing automated offers. Track work in `docs/releases/admin-crm-acceptance.md` A07. |

## Current implementation note

The supplied, registration-redacted Preston fleet image now renders on the Preston site even when no vehicle has yet been published as a public fleet record. The rule is tenant-specific (`mva.localhost`, `manwithavanpreston.co.uk`, or a Man with a Van tenant name); other tenants still require their own published fleet data. The fleet card has descriptive content and no action button.

## Verification evidence

- `verification-artifacts/phase08-stages-20261223-175541.jsonl`: stages 1–5 passed; stage 6 failed.
- `verification-artifacts/phase08-acceptance-20261223-175541.log`: backend 209 tests / 1,228 assertions; stage 3 quality checks; stage 4 dependency, type, lint and unit checks; stage 5 Next.js production build.
- After the Preston fleet rendering fix, `docker compose restart web` completed. `http://localhost:3000/` with `Host: mva.localhost:3000` returned 200 and contained the fleet showcase; `/man-with-a-van-fleet-redacted.png` returned 200 (3,222,147 bytes).
- Admin shell changes: `docker compose exec -T web pnpm typecheck` passed; `pnpm test` passed (4 files, 11 tests); `pnpm lint` exited 0 with six existing warnings. The signed-in owner quotation page showed permission-filtered Sales, Operations and Business Management groups. This is not a replacement for the failed Phase 08 browser acceptance suite.
- No production deployment, DNS change, volume deletion, source commit or push was performed.

## Release conditions

1. Resolve and rerun browser stage 6 against the current source and fixture data.
2. Run the remaining verification stages, including security/media, production image build, encrypted restore, hygiene and restored demo-browser checks.
3. Complete visual, accessibility, customer journey, admin CRM and generated-document reviews.
4. Obtain the external launch approvals and production configuration listed in `docs/operations/production-launch-checklist.md`.
5. Update this ledger and Phase 08 traceability with new command output before considering any release commit.
