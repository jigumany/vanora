# Phase 04 routing integration contract

The application depends on `App\Domains\Routing\RoutingProvider`. Implementations accept WGS84 longitude/latitude endpoints and return a provider name, source, status, integer road distance in metres, integer travel duration in seconds, assumptions, and an optional expiration. Invalid or unavailable routes raise `RouteUnavailable`; callers persist a private `manual_review_required` snapshot and do not substitute straight-line distance.

`MapboxRoutingProvider` is the production adapter. It sends a driving directions request with bounded connection/response timeouts and limited retries. It validates measurement ranges, rounds provider measurements to whole metres and seconds, discards route geometry and raw provider payload, and never logs the URL or access token. Missing credentials fail safely. This adapter has not been verified against live credentials or current provider retention terms; live activation remains a launch blocker until reviewed.

`DeterministicRoutingProvider` accepts only explicitly configured endpoint fixtures. Automated verification uses this adapter and makes no paid external requests. Manual route entry requires the tenant quotation-calculation permission, uses the stored customer journey or an active same-tenant depot, accepts verified coordinates or postcode endpoints, and records integer metres and seconds plus an operator reason, and produces an immutable route snapshot and audit event.

Route snapshots retain encrypted origin/destination data for the tenant request, normalized route measurements, source/provider, assumptions and freshness. Identical concurrent route lookups are serialized with a PostgreSQL advisory lock; a fresh snapshot is reused, while recalculation appends a new immutable snapshot. Audits omit address and coordinate values. Published quotations retain the exact route snapshot identifier and measurements used for calculation.

## Downstream contracts

Phase 05 may consume the normalized route snapshot alongside an accepted quotation revision. It must treat the route as an estimate, independently perform availability and dispatch checks, and must not infer a reservation from quotation acceptance. Phase 06 inventory recognition may propose item dimensions, but it must retain explicit provenance and require customer/provider confirmation before capacity or pricing uses those values.
