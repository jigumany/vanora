# ADR-0033: Verified tenant domains and restricted on-demand TLS

## Status

Accepted for Phase 08 implementation; live DNS and certificate issuance remain externally unverified.

## Context

Phase 07 resolves tenant websites by exact verified host. Production previously mounted a fixed certificate, which could not serve independent tenant-owned apex and `www` domains without manual certificate deployment. Tenant hostname routing also needs a safe primary-domain choice and protection against a recently released hostname being claimed by another tenant.

## Decision

Keep tenant domain ownership, TXT verification, primary selection, publication eligibility and host resolution in the Laravel application. Put Caddy in front of the existing Nginx, web, and PHP-FPM services. Caddy uses restricted on-demand TLS and asks an indexed application endpoint before issuing a certificate. The endpoint authorizes only an exact verified active domain for an active, approved tenant with a published site. The optional platform fallback resolves `{organisation-slug}.{WEBSITE_PLATFORM_DOMAIN}` through the organisation slug; tenant custom domains remain independent of it.

The first verified custom hostname becomes primary. An authorized tenant administrator can change it. Public website pages, canonical metadata, robots and sitemap URLs use the selected primary host; alternate verified hosts redirect to it. Removing a hostname creates a seven-day reassignment hold. Sessions remain host-only, tenant resolution is exact, and Next.js public data fetches remain uncached per request.

## Alternatives considered

- Manually mount one certificate: cannot scale to customer-owned hostnames and requires recurring operator intervention.
- Use DNS-provider API credentials: requires broad vendor-specific credential access and is unavailable across tenant DNS providers.
- Issue certificates for any requested hostname: vulnerable to certificate resource abuse and unauthorized hostname binding.
- Deploy a separate website instance per tenant: duplicates application operations and weakens shared control consistency.

## Consequences

Caddy automatically obtains and renews certificates for authorized domains. Tenants add apex and `www` records separately, verify each through TXT, and point DNS at the reviewed ingress. Operators must keep ports 80/443 reachable, configure `TLS_ISSUER_EMAIL`, and persist the `caddy_data` volume. A `WEBSITE_PLATFORM_DOMAIN` and wildcard DNS are optional and platform-owned.

The Docker production topology publishes only Caddy and separates ingress, application, and internal data networks. Nginx is reachable only inside the application network. Caddy on-demand rate controls remain configured. The API lookup does no DNS request, and an unrecognized hostname receives no certificate authorization.

## Security implications

Custom-domain registration requires authenticated tenant website permission and a random per-domain TXT token; only its hash is stored. A unique database hostname constraint prevents cross-tenant claims. Caddy's public TLS ask endpoint reveals no domain ownership data and returns success only for a currently eligible hostname. Revocation invalidates website caches immediately; existing issued certificates may remain in Caddy storage until expiration, but deleted domains receive no tenant content and cannot be re-registered for seven days.

## Operational implications

Local verification can validate configuration and test multiple tenant hosts against one application. Public DNS ownership, ACME issuance/renewal, certificate rate behavior, hosting DNS, and final publication remain external release checks. Caddy certificate storage can be recreated from verified domains; production backup policy must protect the configured persistent volume or account for certificate reissuance.
