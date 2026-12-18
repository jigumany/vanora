# Phase 07 commercial MVP and operator guide

## Integration map

Phase 07 composes existing Phase 02–06 capabilities instead of adding a second identity, quotation, booking, capacity, availability, AI, or payment system.

| Capability | Existing API/domain | Phase 07 interface |
| --- | --- | --- |
| Tenant identity and sessions | Organisations, active membership context, Sanctum and role permissions | Shared Next.js routes; custom domains remain same-origin through the API proxy |
| Public website lookup | Verified domain records plus explicit local preview mapping | Host-resolved server-rendered Man with a Van template |
| Enabled public services | Tenant `organisation_services`, global service catalogue | Public service cards/details; separate public visibility flag |
| Public fleet | Tenant active vehicles with verified capacity and public visibility | Category cards without registration or compliance data |
| Quotes and guest access | Phase 04 quote request/quotation lifecycle and Phase 06 guest verification/images | Three-step public intake, photo/manual inventory, account and guest follow-up |
| Capacity and pricing | Existing route, capacity, labour, rate, quotation snapshot | Customer-safe summaries from server quotation responses |
| Booking and dispatch | Phase 05 booking, schedule, reservation, allocation and fulfilment | Customer milestones, provider operations and responsive driver screens |
| Payments and documents | Manual confirmed financial entries | Secure quotation revision PDF, booking summary and genuine payment receipt |
| Transactional email | Existing outbox, Horizon and Laravel mail | Quotation lifecycle and booking notifications; local Mailpit |

## First operator setup

The API and web screens use the authenticated organisation workspace at `/app`.

1. **Business profile:** select the verified transport organisation and update its name, logo, public contact details, public address where suitable, opening hours, social links and Google Business Profile link. Values entered in Website Management are displayed only when configured; no demonstration contact details are inserted.
2. **Services and prices:** under Operations, enable the operational services and configure rates in Pricing. Under Website Management, set each public card title, description, display order, photo and visibility separately. Website visibility does not change service eligibility or pricing.
3. **Fleet:** under Operations, verify vehicle capacity and mark suitable active vehicle categories as visible on the public website. In Website Management, configure a public title, customer-friendly capacity guidance, intended use, included equipment and display order for each category. Publish only checked, tenant-approved statements; the website never exposes registration, driver, compliance or raw vehicle measurement records.
4. **Availability and coverage:** use Operations to configure service areas, working schedules, exceptions and resource authorisations. A public slot check is informational and never creates a reservation.
5. **Website content:** open Website Management, set the name, service-area label, tagline, headline, description, palette, public contacts, opening hours, address, social links and editable about/privacy/terms drafts. Open “Preview saved website draft” to inspect saved details and approved media before publication. Use one of the four fixed accessible palettes; arbitrary CSS/HTML is not accepted. Add customer feedback only with a verified source and customer permission; publication remains blocked in production until review-source gates are accepted.
6. **Photographs:** upload JPEG/PNG/WebP photos, choose logo, hero, service-card or fleet-card use, use a title matching the public service/fleet category for card association, and enter useful alternative text. Inspect the private preview, then approve for local preview. For published images, upload and approve a replacement of the same kind; service and fleet replacements must keep the same card title. Production upload/approval remains blocked pending malware scanning.
7. **Domain:** add a hostname, publish the returned TXT record at `_vanora-verification.<hostname>`, then run Verify DNS. An exact verified hostname and published website setting are both required.
8. **Quotes:** review requests in Quotations, inspect photo suggestions and confirm measured inventory, calculate using the existing route/capacity/rate engine, resolve review reasons, then issue an immutable revision.
9. **Bookings:** after customer acceptance, open Bookings, confirm a schedule, check the eligible driver/vehicle pairs and allocate. Drivers update permitted milestones from `/driver/jobs`.
10. **Payments:** record only an externally confirmed payment from the booking screen. Customers can download a receipt only for a confirmed payment entry.

## Local development preview and demo routes

Set an exact mapping in the root `.env`, using the organisation's public ID:

```dotenv
WEBSITE_PREVIEW_HOSTS={"mva.localhost":"01J_ORGANISATION_PUBLIC_ID"}
```

Restart the API and web containers after changing environment configuration, publish the local website settings, then open `http://mva.localhost:3000`. The host must be an exact map key. Unknown hosts and arbitrary query/header organisation IDs never select a tenant. Preview robots and sitemaps are disabled. Add a second exact mapping for a second test tenant to inspect isolation.

- Public homepage: `http://mva.localhost:3000/`
- Customer quote journey: `http://mva.localhost:3000/quote`
- Customer account/booking portal: `http://mva.localhost:3000/bookings`
- Provider workspace: `http://mva.localhost:3000/app`
- Driver interface: `http://mva.localhost:3000/driver/jobs`
- Website management: sign in and open `/app` → Website Management
- Guest request recovery: `http://mva.localhost:3000/quote/access`

The routes are real, but demo data and login credentials are not committed. Use a verified local account and the opt-in local operational seeder documented in the README. Guest access credentials are shown once and are not stored in browser local storage.

## Production restrictions and deferred work

`WEBSITE_PRODUCTION_PUBLICATION_ENABLED` defaults to false. Production website resolution fails closed until a later production acceptance decision. Website media upload and approval also fail closed in production until a real malware-scanning workflow is integrated. Phase 02 platform administration remains locked pending real per-session MFA and account recovery. Live AI/routing configuration, approved storage, external sender configuration, legal content review and launch approval are not claimed here.

National marketplace matching, GPS, native apps, automated payouts, payment gateways, advanced route optimization and a generic page builder remain out of scope. Phase 08 dependencies are tracked in the Phase 07 ledger; Phase 07 does not grant deployment approval.
