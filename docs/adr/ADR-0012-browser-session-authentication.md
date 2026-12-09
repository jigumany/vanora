# ADR-0012: First-party browser sessions

- Status: Accepted for the MVP
- Context: The Next.js browser is a first-party client; bearer tokens in persistent browser storage increase compromise impact.
- Decision: Use Laravel Sanctum stateful session cookies, CSRF protection, credentialed CORS and session regeneration. Password reset/change and account suspension revoke other database sessions and Sanctum tokens. Disable Fortify automatic routes; authentication uses the versioned API. Until a complete per-session MFA challenge and recovery lifecycle exists, deny platform administration outside local/testing, including accounts with an enrollment timestamp.
- Alternatives: JWT/localStorage; custom cryptography; OAuth authorization server for the first-party browser.
- Advantages: Uses Laravel's maintained session, CSRF, password broker and Sanctum behavior; the browser holds no bearer token in localStorage.
- Disadvantages: Separate local origins require exact stateful-domain, cookie and CORS configuration; complete MFA enrollment and recovery are not implemented.
- Consequences: On 2026-12-09, PostgreSQL-backed authentication/security tests and both real Chrome Playwright tests passed. Browser coverage includes HttpOnly cookies, CSRF rejection, email verification, invitations, ownership, platform review, password recovery and old-session invalidation. Production platform access is locked out regardless of enrollment timestamp or the nonproduction bypass setting. Local/testing fixtures exercise platform workflows without claiming that MFA itself is implemented. Full MFA remains a production launch prerequisite.
- Conditions for revisiting: Adopt a separate trusted identity provider, add native clients, or change the browser/API origin topology.
