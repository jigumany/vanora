# Identity and access

## Identity and sessions

Users are global identities with immutable public ULIDs, normalized unique email, verification timestamps and distinct active, suspended and deactivated states. Password hashes and authentication secrets are hidden from API resources. Registration, login, logout, current-user, verification, reset and password-change endpoints use Laravel's password broker and Sanctum's web guard. Sensitive routes are rate-limited. Password resets, password changes and account suspension revoke other database sessions and Sanctum tokens.

The Next.js browser uses Sanctum stateful HttpOnly session cookies, CSRF bootstrap, `credentials: include`, explicit stateful domains and credentialed CORS. Do not persist browser auth tokens in localStorage. Backend feature tests exercise native CSRF rejection and session revocation. The two real Chrome Playwright tests passed on 2026-12-09 against Docker services, covering authenticated cookies, email links, tenant operations, CSRF rejection and password reset/session invalidation. Fortify automatic authentication routes are disabled; the versioned API is the only authentication entry point.

## Membership and roles

Organisation access is an explicit membership row with its own public ULID and lifecycle status. Role/permission definitions and assignments are relational. Platform and organisation scopes are separate. Organization queries and nested member, invitation and audit resources are scoped to explicit context; a public ULID is never authorization. Role actions evaluate persisted permissions immediately, so no stale permission cache is relied on. The matrix is in [permission-matrix.md](../engineering/permission-matrix.md).

Owner-removal actions serialize through the organisation row and require another active owner. The platform user-suspension action locks the user and every organisation where they hold active ownership in sorted order before changing status; this also protects suspended organisations which may be reactivated later. Concurrent PostgreSQL process tests exercise simultaneous owner removal.

## Privileged platform access

Platform APIs require a separately assigned platform role and the server-side `platform.mfa` gate. Platform access is denied outside `local` and `testing`, even when `two_factor_confirmed_at` is present or the nonproduction bypass flag is enabled. An enrollment timestamp does not prove a session completed MFA. Local/testing supports a confirmed fixture or an explicit bypass (off by default). Enrollment, per-session challenge, confirmation and recovery remain a production launch prerequisite. Production-denial tests cover both absent and pre-existing enrollment timestamps.

## Native clients

Future native clients may use scoped Sanctum tokens only after a separate mobile-auth design. Their token lifecycle is distinct from first-party browser sessions.
