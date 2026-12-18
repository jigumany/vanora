# Website tenant resolution

`Host` is read by the Next.js server, normalized to lowercase without a port, and sent as the `hostname` query to `/public/websites/resolve`. No forwarded tenant header, URL organisation identifier or public ULID can override this lookup. Laravel resolves only an exact active verified domain whose organisation is active/approved and has published settings. Unknown or unpublished hosts return 404.

For local development only, `WEBSITE_PREVIEW_HOSTS` is a JSON map from exact hostname to organisation public ID. Preview mapping is ignored in production, still requires an active approved organisation and published setting, and returns no-store content. This map cannot be supplied by a request.

API cache keys include the normalized hostname; settings publication changes, domain changes and media mutations invalidate that tenant's mapped hosts. Next's server fetch is `no-store`. The same resolved organisation ID is used in public image, availability and configured first-party session paths. Public responses exclude driver identities, schedules, registration data, private media, quote requests, prices and booking records.

Public media routes resolve the hostname again and constrain the media row to that organisation and approved status. The authenticated management preview is membership scoped and private/no-store. Guest quote data, customer account data, booking documents and compliance data use separate authorization paths and are never in the public website cache.

`AllowPublishedWebsiteStatefulDomain` adds a host to Sanctum's stateful domain list only for a verified, active, published tenant domain and restores the prior config after the request. The Next same-origin proxy forwards browser CSRF/session headers; arbitrary API origins are not exposed to client code.

Production publication is disabled unless an explicit deployment configuration enables it after production acceptance. Local website preview does not change the global Phase 02 platform MFA/recovery lockout.
