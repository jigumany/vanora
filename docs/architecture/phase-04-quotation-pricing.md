# Phase 04 quotation and pricing model

Phase 04 adds a provider-owned operational quotation process to the existing multi-tenant modular monolith. Global inventory catalogue rows contain illustrative defaults. Every customer quote request stores a copy of the selected description, measurements, weight, handling and flags, so later catalogue edits do not rewrite historic requests or issued offers.

## Inventory and capacity

The customer records collection and delivery separately, including access conditions. Each item has an integer quantity and optional integer millimetre dimensions and gram weight. Unknown measurements are explicit, and catalogue estimates are distinguished from customer declarations and operator measurements. Restricted goods force provider review; prohibited goods are rejected. Catalogue required-equipment codes are separate from handling notes. `InventoryTotals` uses checked integer multiplication and sums; a missing dimension or weight remains unknown rather than becoming zero. Capacity assessment compares those totals and orientation/equipment constraints with active, verified provider vehicles enabled for the requested service. It returns reasons and uncertainty flags. The result is conservative suitability for an indicative quotation, not a three-dimensional packing proof or allocation.

Minimum labour combines item handling, disassembly and access rules. The customer and provider can update item snapshots until inventory is confirmed. Any inventory edit clears confirmation. Provider-side changes are membership scoped and audited.

## Route inputs and snapshots

Coordinates use WGS84 longitude then latitude. Routing is behind a `RoutingProvider` contract. The deterministic provider is used for isolated tests; Mapbox requires a server-side token, bounded timeout/retry and no client exposure. Provider responses are normalized to integer metres and seconds. The tenant/request-scoped route snapshot stores encrypted location payloads and normalized distance, duration, source, assumptions, freshness and status. Raw locations are never copied into audit event metadata. When a route is unavailable or coordinates are absent, distance/time pricing remains unavailable and the quote requires provider review. A provider with the calculate permission may enter an audited measurement from stored journey coordinates or an active same-tenant depot, with a reason.

## Rate cards and calculation

Rate cards belong to one provider. Optional service and vehicle-type applicability is resolved by specificity. Each published version is immutable and has an effective interval; overlapping published intervals for identical applicability are rejected both in the API transaction and by PostgreSQL. A new draft version is required for commercial changes.

Amounts use integer minor currency units and explicit ISO currency. Supported strategies are fixed, distance, hourly and hybrid. Distance is billed from integer metres against a rate per kilometre; time uses integer seconds and a rate per hour. Half values round half-up to the nearest minor unit. Minimums, approved discounts, explicit surcharges and tax are itemized. Inclusive tax is disclosed separately without adding it a second time to payable lines. The pure calculator validates bounds and returns line data whose payable line totals equal the quote total.

The server resolves the applicable rate version and route/capacity data. Browsers cannot submit prices, tax rates or a version belonging to another tenant. A privileged provider adjustment is a signed minor-unit charge or discount, requires a customer-facing line description and an internal reason, recalculates through the same pricing rules and writes a transactional audit event. When no deterministic rate result is available, a provider with override permission can record a manual net amount and tax, but only after the inventory is confirmed and a server-side assessment snapshot exists. That action clears the reviewed draft flags with a reason and produces a reconciled line for a manual offer. Manual review flags can only be cleared on a draft by an authorised reviewer with a recorded reason.

## Quotation lifecycle and customer security

Quotation and revision identifiers are opaque ULIDs; tenant membership and explicit organisation constraints remain the authorization boundary. A quotation number sequence is locked per provider. Issued revision snapshots and their line items are protected by database triggers. Revisions supersede a prior offer without rewriting its commercial terms. A scheduled command marks the current issued revision expired when `valid_until` passes.

Guests receive a cryptographically random bearer credential once, stored only as a SHA-256 hash. A short-lived emailed code verifies contact before private guest operations are available. Guest access uses an Authorization bearer header, has request-specific expiry and rate limits, and responses set `Cache-Control: no-store` and `Referrer-Policy: no-referrer`. Invalid/mismatched credentials return a non-enumerating not-found response. Authenticated customers are linked only when the verified account email matches the submitted contact email; linking revokes the guest credential and moves subsequent access to the authenticated customer API.

Only the latest, unexpired fixed or provider-reviewed manual revision can be accepted. The acceptance row captures exact revision, amount, currency and terms version; a database uniqueness constraint and row locks make concurrent acceptance idempotent. `QuotationAccepted.v1` is written to the existing outbox. Acceptance does not make a booking, reserve capacity or take payment.

## Permissions

Platform inventory view/manage is separate from tenant membership. Platform changes remain behind the real MFA gate. Organisation pricing view/manage/publish, quotation view/create/calculate/issue/revise/override/withdraw and quote-request view/manage are distinct permissions. Controllers scope every provider query by the immutable active `TenantContext` organisation. Public IDs help identify resources but never grant access.

Production remains locked out while real per-session MFA/recovery and malware scanning are incomplete. Live routing credentials are optional for local deterministic acceptance and must not be committed.
