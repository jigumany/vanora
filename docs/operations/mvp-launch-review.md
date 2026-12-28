# MVP launch review - 23 December 2026

Status: NOT READY FOR PRODUCTION. Review remains in progress.

## Verified in this run
- Full verifier infrastructure/application prerequisites: passed.
- Backend regression: 201 tests passed, 1,199 assertions.
- PHP formatting: 459 files passed.
- Larastan: no errors.
- Composer audit: no vulnerability advisories.
- Isolated synthetic query benchmark: passed (not a production capacity guarantee).

Evidence: verification-artifacts/phase08-acceptance-20261223-004104.log and phase08-stages-20261223-004104.jsonl.

## Latest browser and dependency results
The frontend was upgraded to Next.js 16.5.3 and its matching ESLint config; pnpm audit reports no known vulnerabilities. The isolated verifier reached the frontend production build, then its browser suite failed. A direct Playwright rerun completed 4 of 10 scenarios: public quote journeys and tenant host isolation passed; identity, compliance workflow, organisation lifecycle, Phase 04, MFA controls and responsive website checks did not all pass. Compliance upload did not reach a clean scanner state. Docker Desktop later denied CLI access, preventing diagnosis and a final rerun.

Admin dashboard capabilities have been inspected in source but are not verified through an existing administrator MFA session. Seven lint warnings remain (no lint errors).

## Public site and deployment status
The public tenant homepage resolves website configuration from the Laravel API. Its quick quote flow checks route coverage through the public website API and submits quotation requests through the quote API; the availability widget calls the public availability API and explicitly does not reserve resources. These code paths establish local backend integration, not a successful production transaction or production deployment.

The local `mva.localhost` fleet preview was inspected after changing the fallback images to the three Pexels URLs also listed in the V12 prototype. All three rendered as broken images in the browser. This environment could not resolve `images.pexels.com`, and Docker CLI access was denied during this turn, so the assets could not be fetched or rechecked from the application container. Fleet imagery is therefore still a launch blocker; do not treat the current preview as visually fixed. The VPS control-panel URL supplied by the owner is account-specific and did not expose hardware, OS or DNS details to this review. No credentials were requested or used.

The InterServer VPS and `manwithavanpreston.co.uk` are not yet verified as a production target: public IP, DNS apex/www records, host configuration, TLS, production secrets, backup/restore, monitoring, domain ownership and publication gates remain unverified. Production publication remains disabled. Current demo/sample content and the mandatory Phase 08 acceptance gaps below keep this at NO-GO.

## Design
Whole prototype stylesheet sequence is imported and scoped to the selected V12 tenant; its palette is explicitly selected there. Fleet imagery currently fails to load in the local preview (see deployment status). Exact whole-page equivalence is not established. Footer identifies sample service details.

## Release requirements still open
Complete the browser and remaining mandatory Phase 08 acceptance stages. The enterprise shell is a first pass and does not yet constitute complete CRM design-system coverage across all listed workspaces. Verify real business contact details, rates, coverage, operational resources, legal content, domain/DNS, live email/routing/AI as applicable, monitoring and off-site backup restore. Preserve production access/publication controls.

## Independent verification results
The isolated frontend snapshot passed typecheck, lint (one existing MFA image warning), all 11 unit tests, and production build (26 routes). Subsequent CSS/photo layout changes require visual acceptance.
Existing administrator and owner credentials authenticated and reached required MFA enrollment/challenge. Driver and customer authenticated and their role workspaces loaded. No passwords or MFA factors were changed. Privileged dashboard inspection remains blocked pending owner-completed authenticator setup.
Whole-page desktop capture revealed absolute-positioned fleet/service photos escaping their prototype wrappers and obscuring the hero. Direct-child card image positioning was corrected and screenshots are being recaptured. Whole-site V12 equivalence is not yet signed off.

Final local browser rerun: all four account checks passed, including sign-out. Admin and owner stop at MFA enrollment/challenge; driver jobs and customer quotation workspaces load. A prior desktop screenshot showed hero text and quote card after layout correction, with service/fleet images within cards and availability heading contrast corrected. Current fleet photos fail to load, and exact V12 visual acceptance remains open. The admin screenshot shows Set up authenticator, so user enrollment is required before a real privileged-session dashboard review.

## Footer sweep
Corrected four content groups using a four-column desktop grid, explicit footer wordmark styles, consistent link spacing, and responsive two-column/one-column layouts. Chromium checks passed for desktop column alignment and page horizontal overflow at 1440, 768, 390 and 320px. All four local account smoke checks passed again. Mobile full-page screenshot inspected; footer content and copyright fit. Fleet photo loading remains a known content issue; no new production readiness claim.

