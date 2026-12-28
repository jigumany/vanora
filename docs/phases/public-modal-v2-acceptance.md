# Public quotation and contact modals V2

Status: IMPLEMENTED FOR LOCAL REVIEW; NOT ACCEPTED FOR COMMERCIAL RELEASE.

## Requirements traceability

| Requirement | Implementation | Verification evidence | Status |
| --- | --- | --- | --- |
| Open quote and contact from the public tenant website without leaving the page | `apps/web/src/components/public-modal-provider.tsx`; site, service, area, availability, and quote-card triggers | `apps/web/e2e/website.spec.ts`: dialog remains on the homepage URL; service quote opens with a selected service | Verified |
| Seed postcode, service, date, and collection window from the initiating control | Shared modal seed state and quote wizard initial values | `apps/web/e2e/website.spec.ts` checks postcode seeds; service-trigger check verifies non-empty selected service; quote journey tests cover modal entry | Verified |
| Keep the quotation flow tenant scoped and use existing quote APIs | `GuestQuoteWizard` in `apps/web/src/components/phase04-workspace.tsx`; existing website and guest quote APIs | Backend suite, isolated browser journeys, and host resolution journey | Verified for request creation and workflow handoff |
| Support low-friction photo and manual inventory entry | Quote wizard local previews, image replace/remove, camera capture, manual item entry, bounded image count and size; existing private upload and recognition endpoints remain authoritative | Playwright Journey 2 manual inventory and Journey 3 AI failure/manual recovery | Verified for the tested journeys; broader image-recognition acceptance remains governed by Phase 06 |
| Record contact enquiries for the correct tenant and notify its administrators | `PublicContactEnquiryController`, tenant-scoped persistence, and `PublicContactEnquiryMail` | `WebsiteIsolationTest` phone-only case; website modal browser coverage; API regression suite | Verified |
| Responsive accessible dialog and contact options | Native dialog, close control, modal state isolation, responsive CSS, phone/WhatsApp/quote/enquiry options | `apps/web/e2e/website.spec.ts` at 1920, 1440, 768, 390, and 360 px; screenshot artifacts below | Verified at tested viewports |
| Fit desktop dialogs to their content and keep long quote steps scrollable | Shared modal rules in `apps/web/src/app/globals.css`; centered auto-height dialog, 92dvh cap, independently scrolling body, 880px quote and 650px contact width | Focused website browser suite: quote 880px and under 700px tall at desktop; contact 650px and under 600px tall; quote remains visible at 1920, 1440, 768, 390, and 360px | Verified |
| Match contact action hierarchy and present a branded header | Shared modal view state and MVA lockup in `public-modal-provider.tsx`; responsive contact action cards and input sizing in `globals.css` | Browser assertion confirms lime primary quote action, WhatsApp and call destinations, enquiry form visibility, and full-width 390px mobile dialog | Verified |
| Format WhatsApp destination as an international UK number | Contact destination normalization in `public-modal-provider.tsx` | Browser assertion confirms `https://wa.me/447383719954` | Verified |
| Provide a final automatically calculated, reviewable and downloadable quotation | Existing backend calculates drafts and provider issues an immutable quotation revision; the modal submits a request and proceeds through guest verification | The current public flow does not automatically issue a final price/PDF from this modal | Blocked by commercial workflow boundary; no price or sample quote was fabricated |

## Verification

The repository's isolated Docker workflow was run on the current source snapshot:

- Backend: 218 tests, 1,282 assertions passed.
- Laravel Pint: 476 files passed.
- Larastan: 321 files, no errors.
- Frontend typecheck: passed.
- Frontend ESLint: passed with two existing `window.location.assign()` warnings in `apps/web/src/lib/browser-api.ts` lines 29 and 31.
- Vitest: 5 files and 12 tests passed.
- Next.js production build: passed.
- Focused quote workflows: 2 Playwright journeys passed, covering manual inventory and fallback after an AI provider failure.
- Public website/modal browser suite: 2 Playwright tests passed on the final CSS snapshot, including tenant-host isolation, modal view state, width/height caps, lime contact primary action, international WhatsApp link, and 1920, 1440, 768, 390, and 360 px responsive coverage. The isolated verification workflow's Provision, Frontend, Build, and Browser stages passed.
- Live Docker web service was restarted and the refreshed contact modal was inspected in the browser. Its desktop dialog measured 650 × 507px and displayed the branded lockup, primary lime quote action, paired WhatsApp/call cards, and full-width enquiry card.

The full `Stage All` invocation reports a later Stage 8 failure because that stage requires eight CRM desktop/mobile screenshots while the focused `PlaywrightFile` intentionally runs only the quote journeys. The quote journeys themselves passed. The website suite was then run separately and passed.

Visual evidence from the final browser run is saved under `verification-artifacts/crm-v2/website-approved-Man-with--ab3bd--across-supported-viewports/`, including `quote-modal-1920.png`, `quote-modal-1440.png`, `quote-modal-768.png`, `quote-modal-390.png`, `quote-modal-360.png`, `contact-modal-desktop.png`, and `contact-enquiry-mobile.png`.

## Release blockers and limits

1. This flow creates a guest quotation request; the provider must review and issue a quote before the customer receives an authoritative price and downloadable issued quotation. Turning this into automatic instant quoting requires the tenant pricing, routing, capacity, and provider-issued revision flow to be wired and verified end-to-end. Do not advertise an instant price until that acceptance passes.
2. The backend sends contact enquiry notification through the existing outbox. A real tenant production mail transport and delivery must be verified before launch.
3. Phase 06 remains the authority for production image quarantine, malware scanning, AI provider behavior, cost limits, and human confirmation. Passing the scoped browser fallback journey is not Phase 06 acceptance.
4. The separate full CRM screenshot evidence stage was not satisfied by a website-only Playwright run; this report does not claim CRM visual acceptance.

No database volumes were reset and no commit was created.
