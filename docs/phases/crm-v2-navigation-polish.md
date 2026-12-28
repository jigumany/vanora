# CRM V2 navigation polish acceptance

**Status:** Implemented; focused navigation regression passed. Not a deployment approval.

## Verified causes

- The CRM shell and user/organisation loading lived in the `/app` page tree. Nested module routes did not have a persistent application layout to own them.
- The main workspace content was keyed by pathname, causing the scroll container itself to be replaced on route changes.
- Global document smooth scrolling competed with the CRM content scroll area. Scrollbar presence could therefore change document width and shift header controls.
- Overview attention data refetched on every pathname change, so the quotation counter could briefly disappear while each route loaded.

## Changes

- `/app/layout.tsx` now owns the session and `CrmShell` for the whole CRM route segment. Authentication and active organisation state survive module navigation; destination page content changes inside the shell.
- The main content scroll container stays mounted. New module links start at the top; browser back restores the saved tenant-and-route position after the App Router applies its history transition. Changing organisations clears saved scroll positions.
- CRM uses a viewport-height shell with one internal content scroller and a stable scrollbar gutter. The shared sidebar and header stay in place.
- Route changes use a short opacity transition. Reduced-motion preferences turn off route and loading animations. An App Router loading skeleton avoids a blank module area.
- Overview notices are loaded once per active organisation and remain available during module navigation.
- Search shortcut layout no longer wraps, and the route regression checks for horizontal overflow at all supplied viewport widths.

## Geometry and browser evidence

The supplied browser findings recorded a 15px document-width difference and 15px horizontal movement in the global search. This turn did not instrument a separate pre-change baseline. The new Playwright regression samples the shared shell and header controls on animation frames across the full forward and reverse module route list at 1440×720; each sampled rectangle is asserted within 1 CSS pixel of the initial shell geometry. It also asserts that the shell DOM node stays connected and workspace content remains mounted.

The same test verifies a saved scroll position across browser back, reduced-motion behavior, and no horizontal overflow at 1920, 1440, 1024, 768, and 390px. It attaches the frame-by-frame geometry samples to the Playwright result as JSON.

## Verification performed

- Isolated backend regression: **218 passed, 1,282 assertions**. This passed before the final UI-only scroll-restoration adjustment; no API or backend files changed afterward.
- Frontend TypeScript, ESLint, and Vitest passed after the final code changes. Vitest: **12 passed**. ESLint reports two pre-existing `no-location-assign-relative-destination` warnings in `src/lib/browser-api.ts` and no errors.
- Production frontend build passed after the final code changes.
- Focused isolated Playwright navigation regression passed after the final code changes. It covered forward and reverse navigation across the CRM modules, shell geometry, browser-back restoration, five viewport widths, and reduced motion.
- The full CRM screenshot evidence stage was not run for this focused test file; it requires the eight standard CRM screenshots from the broader browser suite.

## Remaining boundaries

- Navigation duration and layout-shift entries were not benchmarked; the regression validates geometry and visibility, not timing or CLS scores.
- The browser matrix checks shell geometry during route changes at 1440px and checks overflow at every requested width. It does not repeat the frame-by-frame geometry assertions at each width.
- Existing module-specific Inbox seam styling and full CRM visual consistency were not changed as part of this navigation fix.
- No deployment was performed.
