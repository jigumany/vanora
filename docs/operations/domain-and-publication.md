# Tenant domain and website publication

Tenant public content is served only when the exact hostname maps to an active domain record with successful ownership verification, an active organisation with approved verification, and a published website configuration. Domain verification uses a per-domain token hash; never expose the token in normal website summaries. An exact host is used; wildcard matching is not an authorization mechanism. Suspended or unpublished records fail closed and cache invalidation follows relevant changes.

For each production domain:

1. Obtain written tenant authorization and verify DNS control through the application's challenge record.
2. Add each hostname independently (including both the apex such as `mav-with-a-van.co.uk` and `www.mav-with-a-van.co.uk` when both are needed). Add the requested `_vanora-verification` TXT record, then point the hostname's A/AAAA record or CNAME at the reviewed HTTPS ingress.
3. Review terms, privacy content, contact details, business approval, image alt text and every media scanner status.
4. Approve only after all required hero/service/fleet media have a clean scan result. Verify direct requests to unverified, suspended, unpublished and cross-tenant hostnames return no tenant content.
5. Confirm tenant-host stateful auth is allowed only for the exact active approved published domain.

The first-party `manwithavanpreston.co.uk` and `www.manwithavanpreston.co.uk` hostnames use Caddy's automatic HTTPS so the owner can reach registration and website setup before tenant records exist. Caddy obtains and renews free certificates and stores certificate state in the persistent `caddy_data` volume. Public tenant content remains fail-closed until production publication is enabled and the exact tenant domain is active and DNS-verified, the organisation is active and approved, and the website is published. All other custom SNI hostnames continue to use restricted on-demand TLS, which asks the API for authorization before issuance. Ports 80 and 443 must reach Caddy; the internal Nginx, FPM, database and Redis services are not published. The authorization endpoint performs a bounded indexed lookup and does not make DNS requests.

When production publication is enabled, the API also requires an active and approved organisation, a verified custom domain or configured platform fallback, a public email or telephone number, non-empty privacy, terms and cancellation content, and a clean scan result for every approved website image. The business owner still has to confirm that legal copy is approved; the platform does not generate legal terms.

Tenant admins can select a primary verified hostname. Public pages on alternate verified tenant domains redirect to that primary hostname, and canonical/SEO metadata uses it. Deleting a hostname invalidates its cache and prevents a different tenant from claiming it for seven days. The optional platform fallback uses `{organisation-slug}.{WEBSITE_PLATFORM_DOMAIN}`; the platform operator must point that domain's wildcard DNS to the ingress and configure the suffix. Tenants do not need a Vanora subdomain when using their own domain.

Automatic issuance still requires valid public DNS and externally reachable ports 80/443. The local environment has no domain ownership proof, public DNS, or live ACME validation, so those external paths remain unverified. Production website publication remains disabled in `compose.production.yaml` until the launch checklist has been accepted.
