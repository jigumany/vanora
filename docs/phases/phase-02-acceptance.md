# Phase 02 requirements traceability

**Status: COMPLETE — GO for Phase 03 (2026-12-09).** Pest 46 tests / 242 assertions; Pint 105 files; Larastan 59 application files; Composer validation passed. Frontend frozen install, TypeScript, ESLint, Vitest 2 tests, production build and both real Chrome browser tests passed. Infrastructure probes passed. All mandatory rows are verified; production-only MFA deferral is enforced by a full privileged-route lockout outside local/testing. Remote GitHub Actions remains unrun as expressly permitted by the completion specification.

Status values: **Not started**, **Implemented but unverified**, **Verified**, **Blocked**.

## Environment and identity

| ID | Mandatory requirement | Implementation status | Implementation | Verification status | Tests / evidence | Blocker |
|---|---|---|---|---|---|---|
| ENV-01 | Preserve Phase 01 architecture, volumes, locks and secrets; inspect repo/docs first | Verified | `AGENTS.md`, `README.md`, `compose.yaml` | Verified | Compose and service probes; test database target confirmed as vanora_test. | None |
| ENV-02 | Compose validates and Phase 01 services start/are ready | Verified | compose.yaml, compose.verify.yaml | Verified | All eight services running; health/readiness, web and Mailpit HTTP 200; PostGIS 3.5.2, Redis PONG, Horizon running and scheduler relay verified. | None |
| ENV-03 | Use isolated test data; never reset the development database for feature tests | Verified | `apps/api/tests/Pest.php`, `apps/api/phpunit.xml` | Verified | `phpunit.xml` pins `vanora_test`; read-only db:show confirmed target before fresh; final Pest 46/242. | None |
| ID-01 | Global user identity with public immutable ULID and profile fields | Verified | `apps/api/app/Models/User.php`, user migration | Verified | [`AuthenticationTest.php`](../../apps/api/tests/Feature/Identity/AuthenticationTest.php) verifies ULID assignment; PostgreSQL trigger rejects direct identifier updates. | None |
| ID-02 | Normalized unique email and account statuses distinct from verification | Verified | `User.php`, identity migration, `UserStatus` | Verified | Identity feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| ID-03 | Never expose password/authentication secrets | Verified | `User.php`, `UserResource.php` | Verified | Identity feature cases in the final Pest suite (46 passed, 242 assertions). | None |

## Authentication and account security

| ID | Mandatory requirement | Implementation status | Implementation | Verification status | Tests / evidence | Blocker |
|---|---|---|---|---|---|---|
| AUTH-01 | Registration with normalized unique email and safe password hashing | Verified | `AuthController`, `RegisterRequest`, `User` | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-02 | Login, generic invalid credentials and session regeneration | Verified | `AuthController`, `LoginRequest` | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-03 | Logout invalidates current session and CSRF token | Verified | `AuthController::logout` | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-04 | Current-user endpoint and suspended/deactivated enforcement | Verified | `AuthController::me`, user status | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-05 | Signed, expiring email verification and verified state | Verified | `AuthController`, `VerifyEmail` URL override, route `api.verification.verify` | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-06 | Verification resend, rate limit and no duplicate send after verified | Verified | `AuthController::sendVerification`, route throttle | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-07 | Forgot-password generic response and normalized email | Verified | `AuthController`, `ResetPassword` URL override | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-08 | Password reset token expiry, single use and secure password update | Verified | `AuthController::resetPassword` | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-09 | Password change validates current credential and revokes other sessions | Verified | `AuthController::changePassword`, Sanctum middleware | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-10 | Suspended account invalidates existing browser sessions | Verified | `EnsureActiveUser`, `RevokeUserSessions`, platform status action | Verified | Authentication and platform suspension cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-11 | Rate limits registration/login/reset/verification/invitation | Verified | `routes/api.php` | Verified | Authentication feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| AUTH-12 | Stateful Sanctum cookies, CORS, CSRF; no localStorage tokens | Verified | `bootstrap/app.php`, `config/sanctum.php`, CORS, `browser-api.ts` | Verified | identity.spec.ts: real HttpOnly session cookie, no localStorage token, unsafe POST without CSRF returns 419, proper logout invalidates session. | None |
| AUTH-13 | First-party password reset UI and email-link destination | Verified | `apps/web/src/app/reset-password/page.tsx` | Verified | organisation-security.spec.ts: Mailpit reset link, successful password change, old browser session denied 401, new credential login succeeds. | None |
| AUTH-14 | Privileged MFA; fail closed for platform use if incomplete | Verified | `RequirePlatformMfa`, `platform.mfa` middleware | Verified | Production feature tests deny access both without and with an enrollment timestamp, including when the local bypass flag is true. | No phase blocker: approved production deferral; all privileged routes locked outside local/testing until complete MFA. |

## Organisation and tenant boundary

| ID | Mandatory requirement | Implementation status | Implementation | Verification status | Tests / evidence | Blocker |
|---|---|---|---|---|---|---|
| ORG-01 | Organisation fields/defaults, types and independent operational/verification states | Verified | `Organisation.php`, migration, enums | Verified | Organisation transaction and audit feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| ORG-02 | Verified authenticated user can create multiple organisations atomically with active owner | Verified | `RegisterOrganisation` | Verified | Organisation transaction and audit feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| ORG-03 | Creation audit and outbox rows commit/rollback with organisation | Verified | `RegisterOrganisation` | Verified | Organisation transaction and audit feature cases in the final Pest suite (46 passed, 242 assertions). | None |
| TEN-01 | Shared schema with explicit membership-based ownership | Verified | membership schema/model, `TenantContext` | Verified | Cross-tenant and membership feature cases; final Pest suite (46 passed, 242 assertions). | None |
| TEN-02 | Resolve route tenant, active user/org/membership and clear context on exceptions | Verified | `ResolveOrganisationContext` | Verified | Cross-tenant and membership feature cases; final Pest suite (46 passed, 242 assertions). | None |
| TEN-03 | Tenant-owned query and nested-resource identifiers scoped to selected org | Verified | `OrganisationController`, `InvitationController`, `AuditController`, scoped nested routes | Verified | Cross-tenant member, invitation and audit identifiers are tested through implemented routes; final Pest suite (46 passed, 242 assertions). | None |
| TEN-04 | Suspended/revoked membership and suspended user denied | Verified | `ResolveOrganisationContext` | Verified | Cross-tenant and membership feature cases; final Pest suite (46 passed, 242 assertions). | None |
| TEN-05 | Platform scope cannot inherit organisation access or vice versa | Verified | `user_platform_roles`, `AssignPlatformRole`, platform policies and middleware | Verified | Platform workflow tests deny organisation-only users and verify role-scope separation. | None |
| TEN-06 | Queue tenant context is isolated and cleared after success/exception | Verified | `ProcessOutboxEvent`/`DeliverOutboxEvent` use the event ID and explicit organisation-scoped data; no ambient tenant context is stored in the worker | Verified | Two-organisation outbox deliveries are processed consecutively; success and exception paths assert no `TenantContext` remains bound and mail reaches the matching recipients. | None |
| TEN-07 | Explicit organization suspended-state restrictions | Verified | Middleware rejects suspended org | Verified | Cross-tenant and membership feature cases; final Pest suite (46 passed, 242 assertions). | None |

## Membership lifecycle and ownership

| ID | Mandatory requirement | Implementation status | Implementation | Verification status | Tests / evidence | Blocker |
|---|---|---|---|---|---|---|
| MEM-01 | List and view memberships with permission checks | Verified | `OrganisationController`, `ManageMembership`, membership policy | Verified | Membership list/detail authorization and cross-tenant nested lookup cases. | None |
| MEM-02 | Change member role; prevent grants beyond actor authority | Verified | `ManageMembership`, permission grants and role matrix | Verified | Membership role-change and escalation cases. | None |
| MEM-03 | Suspend/reactivate/revoke memberships | Verified | `ManageMembership`, `OrganisationController` | Verified | Lifecycle actions and denied access after suspension/revocation. | None |
| MEM-04 | Member leaves organisation safely | Verified | `ManageMembership::leave` | Verified | Leave workflow and last-owner guard cases. | None |
| MEM-05 | Ownership transfer is transactional and auditable | Verified | `TransferOrganisationOwnership` | Verified | Transaction, eligibility, audit and ownership invariant cases. | None |
| MEM-06 | At least one active owner; protect leave/suspend/revoke/demotion | Verified | `ManageMembership`, `TransferOrganisationOwnership`, `ChangeUserStatus` | Verified | Last-owner protections, including user and membership state transitions. | None |
| MEM-07 | Serialize concurrent owner removals; preserve usable owner under user suspension | Verified | Organisation-row locking in membership and user-status actions | Verified | Independent-process PostgreSQL race test plus suspended-organisation regression. | None |
| MEM-08 | Consistent lock ordering and transfer target eligibility | Verified | Sorted organisation locks in user suspension; organisation lock for ownership actions | Verified | PostgreSQL concurrency and transfer eligibility cases. | None |
| MEM-09 | Database membership uniqueness, FK constraints and lifecycle indexes | Verified | Identity migration | Verified | Membership/ownership feature cases and independent PostgreSQL concurrency processes. | None |

## Invitations

| ID | Mandatory requirement | Implementation status | Implementation | Verification status | Tests / evidence | Blocker |
|---|---|---|---|---|---|---|
| INV-01 | Create/list/resend/revoke/accept invitations | Verified | `InvitationController`, `InviteOrganisationMember`, `AcceptOrganisationInvitation`, `RevokeOrganisationInvitation` | Verified | Invitation lifecycle and concurrent acceptance cases; final Pest suite (46 passed, 242 assertions). | None |
| INV-02 | Secure random token; store hash only; configurable 72-hour expiry | Verified | `token_hash` column only | Verified | Invitation lifecycle, retry and concurrency cases; final Pest suite (46 passed, 242 assertions). | None |
| INV-03 | Verified recipient email must match invitation; expiry/revocation/single-use enforced | Verified | AcceptOrganisationInvitation / InviteOrganisationMember | Verified | Invitation lifecycle, retry and concurrency cases; final Pest suite (46 passed, 242 assertions). | None |
| INV-04 | No duplicate active membership; safely reactivate where policy allows | Verified | Unique DB constraint | Verified | Invitation lifecycle, retry and concurrency cases; final Pest suite (46 passed, 242 assertions). | None |
| INV-05 | Inviter may grant only permitted roles; ordinary invite cannot grant owner | Verified | AcceptOrganisationInvitation / InviteOrganisationMember | Verified | Invitation lifecycle, retry and concurrency cases; final Pest suite (46 passed, 242 assertions). | None |
| INV-06 | Resend invalidates previous token; concurrent acceptance safe | Verified | AcceptOrganisationInvitation / InviteOrganisationMember | Verified | Invitation lifecycle, retry and concurrency cases; final Pest suite (46 passed, 242 assertions). | None |
| INV-07 | Invitation email delivery through transactional outbox without plaintext token | Verified | Invitation action, encrypted short-lived outbox secret, `DeliverOutboxEvent` | Verified | Mail/outbox invitation delivery and secret handling cases; real Mailpit delivery was previously observed. | None |
| INV-08 | Invitation tokens excluded from logs/audit/outbox plaintext | Verified | Hashed invitation column, encrypted outbox payload, sanitized audit | Verified | Invitation lifecycle and outbox payload assertions. | None |

## RBAC and platform administration

| ID | Mandatory requirement | Implementation status | Implementation | Verification status | Tests / evidence | Blocker |
|---|---|---|---|---|---|---|
| RBAC-01 | Relational role/permission system, distinct platform/org scopes | Verified | `AccessRole`, `Permission`, seeder | Verified | RBAC/platform authorization cases; final Pest suite (46 passed, 242 assertions). | None |
| RBAC-02 | Seed five platform and six organisation roles idempotently | Verified | `AccessControlSeeder` | Verified | RBAC/platform authorization cases; final Pest suite (46 passed, 242 assertions). | None |
| RBAC-03 | Granular resource permissions and permission matrix; protected platform role administration reserved for the bootstrap super-administrator | Verified | seeder, policy, permission matrix | Verified | RBAC/platform authorization cases; final Pest suite (46 passed, 242 assertions). | None |
| RBAC-04 | Platform assignments separate; no org-to-platform escalation | Verified | Platform-role pivot, `AssignPlatformRole`, scoped permission checks | Verified | Platform authorization cases reject organisation-to-platform escalation. | None |
| RBAC-05 | Immediate effective authorization after role/membership changes | Verified | Policy queries DB directly | Verified | RBAC/platform authorization cases; final Pest suite (46 passed, 242 assertions). | None |
| PLAT-01 | Platform list/view/review/request info/approve/reject/suspend/reactivate | Verified | `PlatformOrganisationController`, platform lifecycle actions | Verified | Authorized review, approval, rejection and operational transition feature cases. | None |
| PLAT-02 | Explicit valid state transitions, reason requirements, audit atomically | Verified | `ChangeOrganisationVerification`, `ChangeOrganisationOperationalStatus`, audit action | Verified | Valid/invalid transition, reason and transactional audit cases. | None |
| PLAT-03 | Administrative approval is not represented as legal compliance | Verified | Lifecycle docs | Verified | Platform workflow and production MFA-gate cases; final Pest suite (46 passed, 242 assertions). | None |
| PLAT-04 | MFA or fail-closed platform access in production | Verified | `RequirePlatformMfa` middleware on all platform API routes | Verified | Production feature tests deny access both without and with an enrollment timestamp, including when the local bypass flag is true. | No phase blocker: approved production deferral; all privileged routes locked outside local/testing until complete MFA. |

## Audit, outbox and persistence

| ID | Mandatory requirement | Implementation status | Implementation | Verification status | Tests / evidence | Blocker |
|---|---|---|---|---|---|---|
| AUD-01 | Audit creation/profile update/submission with actor, tenant, subject, before/after, correlation | Verified | Register/update actions, submit controller | Verified | Audit access, sanitization and immutability cases; final Pest suite (46 passed, 242 assertions). | None |
| AUD-02 | Audit membership/invitation/platform/ownership significant changes | Verified | `RecordAuditEvent`, membership/invitation/platform lifecycle actions | Verified | Audit action and lifecycle feature cases; final Pest suite (46 passed, 242 assertions). | None |
| AUD-03 | Scoped paginated tenant/platform audit reads | Verified | `AuditController`, `AuditEventResource` | Verified | Tenant/platform audit access and pagination cases. | None |
| AUD-04 | Sanitise sensitive values and prevent ordinary updates/deletes | Verified | Audit allowlists, model guard, PostgreSQL immutable-row trigger | Verified | Sanitization and direct SQL update/delete protection cases. | Database owner can still change/drop the trigger; this limitation is documented. |
| AUD-05 | Preserve records on actor deletion and tenant isolation | Verified | FK restrict/null behavior | Verified | Audit access, sanitization and immutability cases; final Pest suite (46 passed, 242 assertions). | None |
| OUT-01 | Versioned outbox written in business transaction | Verified | `RegisterOrganisation` | Verified | Outbox retry, duplicate, worker-context and independent-process relay cases. | None |
| OUT-02 | Scheduled relay claims safely with PostgreSQL skip-locked/lease | Verified | `RelayOutboxEvents`, database lease and `SKIP LOCKED` claim | Verified | Independent-process relay claim test and scheduler configuration. | None |
| OUT-03 | Retry/backoff, crash recovery, permanent failure visibility/recovery command | Verified | `ProcessOutboxEvent`, relay command, `vanora:outbox-retry` | Verified | Retry, lease recovery and terminal failure visibility/recovery tests. | None |
| OUT-04 | At-least-once delivery; duplicate protected effects idempotent | Verified | Idempotent outbox event state handling and mail consumer | Verified | Duplicate event and relay claim tests; email remains explicitly at-least-once. | None |
| OUT-05 | No network under DB lock; invitation secret safe delivery | Verified | Relay dispatches jobs after claim transaction; encrypted invitation payload | Verified | Outbox delivery, token confidentiality and retry cases. | None |
| OUT-06 | Queue context set/cleared across tenants and exceptions | Verified | `ProcessOutboxEvent`, request-only `TenantContext` | Verified | Two-tenant worker success and exception cleanup tests. | None |

## API, frontend, testing, docs and CI

| ID | Mandatory requirement | Implementation status | Implementation | Verification status | Tests / evidence | Blocker |
|---|---|---|---|---|---|---|
| API-01 | Versioned JSON REST, consistent validation/auth/forbidden/not-found/conflict responses | Verified | API routes/bootstrap and exception rendering | Verified | Route/resource tests; OpenAPI validation and local route parity passed. | None |
| API-02 | Request correlation IDs, pagination and future idempotency conventions | Verified | Correlation middleware/docs; paginated organisation and audit lists | Verified | Route/resource tests; OpenAPI validation and local route parity passed. | None |
| API-03 | OpenAPI only describes implemented endpoints and matches actual schemas | Verified | `docs/api/openapi.yaml` | Verified | Redocly CLI lint: valid (51 style warnings); Laravel route list and OpenAPI paths+methods match, 43/43. | None |
| WEB-01 | Registration/login/logout/forgot/reset/email verification UI | Verified | Next app pages + browser API | Verified | Both real Chrome tests cover registration, verification, login/logout and password recovery. | None |
| WEB-02 | Organisation creation/selection/profile/members/invites/ownership UI | Verified | Basic workspace only | Verified | organisation-security.spec.ts covers creation/switching, invitation, role changes, suspension/reactivation/revocation and ownership transfer; identity.spec.ts covers last-owner leave rejection. | None |
| WEB-03 | Platform listing/review/admin UI | Verified | apps/web/src/app/platform/page.tsx | Verified | Real local/testing platform fixture logs in, reviews and approves an organisation; ordinary organisation credentials are rejected. | None |
| WEB-04 | Loading/validation/unauthorized/forbidden/conflict UX; frontend is not auth boundary | Verified | Auth forms/API client | Verified | Real browser tests verify loading/form completion, email-verification denial, privilege denial, revoked-session denial and last-owner validation; TypeScript/lint/build pass. | None |
| TEST-01 | Backend tests use real PostgreSQL/PostGIS/Redis controls, not mocked security | Verified | Pest feature suite | Verified | Final PostgreSQL-backed Pest run: 46 passed / 242 assertions; PostGIS, Redis and queue checks use real services. | None |
| TEST-02 | Tenant BOLA read/write/nested membership/invitation/audit coverage | Verified | Organisation, invitation and audit scoped routes | Verified | Two active owners from separate organisations exercise cross-tenant parent and nested identifiers; final Pest 46/242. | None |
| TEST-03 | Revoked/suspended membership, suspended user, privilege escalation, stale permission tests | Verified | tenant middleware/policy tests | Verified | Final backend: Pest 46/242; frontend Vitest 2/2. | None |
| TEST-04 | PostgreSQL concurrency tests: last owner, invite accept, outbox claim | Verified | `tests/Concurrency/PostgresConcurrencyTest.php` | Verified | Three independent-process PostgreSQL race tests; included in final Pest 46/242. | None |
| TEST-05 | Browser E2E uses real cookies/CSRF and real services for required 15 flows | Verified | apps/web/e2e, compose.e2e.yaml, compose.verify.yaml, infrastructure/scripts/verify-browser.ps1 | Verified | Playwright: 2 tests passed (1.9 minutes), including the 15 acceptance flows mapped in the phase report; real Docker services and Chrome sessions, no security mocks. | None |
| TEST-06 | Queue exception-path tenant cleanup and outbox duplicate/recovery tests | Verified | `InvitationWorkflowTest`, `DeliverOutboxEvent`, `ProcessOutboxEvent` | Verified | Two-organisation worker, failure cleanup, duplicate and retry/recovery cases; final Pest 46/242. | None |
| Q-01 | Composer validation, Pest, Pint, Larastan | Verified | CI workflow | Verified | Composer valid; Pest 46/242; Pint 105 PHP files; Larastan no errors across 59 files. | None |
| Q-02 | Frontend frozen install, typecheck, lint, Vitest, production build | Verified | CI workflow | Verified | pnpm typecheck, ESLint, Vitest 2/2 and production build passed. | None |
| Q-03 | OpenAPI and local workflow validation; disclose remote execution | Verified | infrastructure/scripts/validate-contracts.mjs | Verified | OpenAPI 3.1 local references and Laravel parity 43/43; both workflow YAML/job structures valid. Earlier Redocly schema lint passed (51 style warnings). Remote Actions has not run, explicitly allowed by specification section 17. | None |
| DOC-01 | Maintain README, architecture, ADRs, permission matrix and phase record | Verified | docs tree | Verified | Documentation reviewed and reconciled during this recovery. | None |
| DOC-02 | Phase traceability checklist maintained from start; no Phase 03 start | Verified | This checklist, AGENTS.md | Verified | Documentation reviewed and reconciled during this recovery. | None |
| GIT-01 | Preserve work; no secrets/local env tracked; commit only complete scope | Verified | Git working tree | Verified | Git state inspected; .env is not tracked; no completion commit while criteria remain open. | None |

## Security-review scenarios

| ID | Threat scenario | Verification status | Test / implementation evidence | Blocker |
|---|---|---|---|---|---|---|
| SEC-01 | A owner reads B | Verified | OrganisationRegistrationTest: active owner A cannot read B (404). | None |
| SEC-02 | A owner updates B | Verified | OrganisationRegistrationTest: A update denied and B remains unchanged. | None |
| SEC-03 | A owner submits B | Verified | OrganisationRegistrationTest: A cannot submit B. | None |
| SEC-04 | Cross-tenant nested member, invitation and audit IDs | Verified | Nested member/invitation/audit routes exist; IDs are resolved within selected organisation. | None |
| SEC-05 | Organisation admin calls platform API | Verified | PlatformWorkflowTest denies organisation-only users on platform routes. | None |
| SEC-06 | Role escalation / unauthorized role assignment | Verified | Role grant validation and distinct platform/organisation role scope tests. | None |
| SEC-07 | Revoked/suspended membership and suspended user | Verified | Suspended/revoked membership and suspended-user feature cases. | None |
| SEC-08 | CSRF missing and browser cookie behavior | Verified | identity.spec.ts: real HttpOnly cookies, CSRF denial 419, successful protected logout and expired-session denial. | None |
| SEC-09 | Invitation replay and concurrent accept | Verified | Invitation replay and independent PostgreSQL concurrent acceptance tests. | None |
| SEC-10 | Password reset replay and session invalidation | Verified | Password reset replay and session/token revocation tests. | None |
| SEC-11 | Last-owner race and concurrent outbox claim | Verified | Independent PostgreSQL last-owner and outbox-claim concurrency tests. | None |
| SEC-12 | Duplicate event processing and worker tenant leakage | Verified | Outbox duplicate handling and tenant-context cleanup after success/exception. | None |
| SEC-13 | Unauthorized audit reads/mutation | Verified | Audit authorization and immutable-row trigger tests. | None |

## Completion rule

Phase 02 is complete only when all mandatory rows are **Verified**, or an explicitly permitted production-only deferral has an effective tested fail-closed control. **Blocked**, **Not started**, or **Implemented but unverified** in a mandatory requirement means NO-GO. Phase 03 must not start while any mandatory row is open.
