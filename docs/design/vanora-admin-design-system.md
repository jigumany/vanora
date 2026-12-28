# Vanora administrative design system

Status: initial foundation for Phase 08 CRM refinement. This document applies to authenticated platform and company workspaces. It does not apply to the approved V12 public website or customer-facing quote documents.

## Principles

- Lead with the business task and current state, then offer the next permitted action.
- Keep platform administration separate from company operations.
- Hide actions a user cannot perform, while explaining limited workspace access.
- Use real, tenant-scoped data. Label incomplete or unavailable metrics instead of implying zero.
- Group long forms by business task. Keep Laravel validation and authorization authoritative.
- Keep financial and status changes explicit and auditable.

## Tokens

The existing `enterprise-app` is the shared token boundary. Keep new authenticated workspace pages inside it rather than creating a competing palette.

| Token | Value | Use |
|---|---|---|
| Navigation | `#18243a` | Platform and company sidebar |
| Primary | `#4d46d8` | Admin links, focus and primary actions |
| Canvas | `#f5f7fb` | Workspace background |
| Surface | `#ffffff` | Cards and forms |
| Text | `#172337` | Headings and body copy |
| Border | `#e4e8ef` | Dividers and card edges |
| Success | `#087c56` on pale green | Completed or successful actions |
| Error | `#bb3446` on pale red | Failed actions and validation |
| Warning | `#97600d` on pale amber | Review and attention states |

## Typography and spacing

Use the Inter stack with system fallbacks in the authenticated workspace. Do not use the oversized italic display style from the marketing site. Page titles are 22–25px; section titles 16–20px; body copy 13–14px; supporting labels 10–12px. Use the existing Tailwind spacing utilities and CSS values in `enterprise.css`; prefer 4px increments, with 12–24px gaps for grouped content.

## Navigation and shell

`EnterpriseShell` owns the workspace frame, identity, breadcrumbs, permission-filtered navigation, workspace search and account menu. Company navigation is grouped into Workspace, Sales, Operations and Business Management. Platform navigation is grouped into Platform, Companies & People, Operations and Governance. Do not create links to unsupported routes or infer authorization from visibility. Explain when the current role only has overview access.

## Page patterns

- Page header: clear business title and concise workspace context.
- Overview: real current workload, a prioritized action queue, and links to permitted workspaces. A metric must represent complete data or explicitly say it is a partial sample.
- Tables: use server filtering/pagination where available, with explicit loading, empty and error states.
- Forms: persistent labels, grouped sections, inline validation, disabled duplicate submits, and success/error feedback.
- Detail views: status and next permitted action first; then customer, route, items, commercial summary and real activity.
- Status: use actual domain states and semantic color. Never imply a draft is issued or a quote acceptance is a booking.
- Dialogues and drawers: keep focus visible, label controls, and explain the effect of destructive or financial actions.

## Accessibility and responsive behavior

Retain keyboard focus indicators, semantic navigation labels, accessible form names and readable contrast. Keep tables horizontally scrollable on narrow screens. The sidebar must have a clear mobile open/close state. Respect reduced-motion preferences. Validate important workflows at desktop and mobile widths.

## Current boundary

The company workspace presently provides Overview, Quotations, Bookings & dispatch, Availability, Drivers & vehicles, Pricing, Website & media and Organisation settings, subject to membership permissions. Customers and invoices are not currently presented as company workspace routes. Do not add placeholder navigation for unsupported modules. Quotation requests currently enter the existing guest verification and provider review lifecycle. Instant customer-facing prices require confirmed tenant rates and capacity before they can be presented as commercial offers.
