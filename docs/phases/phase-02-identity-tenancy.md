# Phase 02 — Identity, organisations, multi-tenancy and RBAC

**Status: COMPLETE — GO for Phase 03.** Verification completed on 2026-12-09. This approves the next development phase, not production deployment. Full privileged MFA is deferred under the explicitly approved fail-closed restriction: platform administration is denied outside local/testing, even for a user with a stored enrollment timestamp.

The requirements ledger is [phase-02-acceptance.md](phase-02-acceptance.md). Baseline commit was `5dd3cc5`. The completion commit is the commit introducing this report; identify it with `git log -1 --format="%h %s" -- docs/phases/phase-02-identity-tenancy.md`.

## Delivered architecture

One Laravel application retains conventional routing, providers, middleware, controllers, requests, resources and policies. Focused domain actions implement identity session revocation, organisation membership/lifecycle, ownership, invitations, platform access, audit and the transactional outbox. Shared-schema tenancy is membership-based: request context is immutable, parent/nested queries are explicitly scoped, policies check current persisted permissions, and database constraints protect invariants. Public ULIDs are immutable identifiers, never access controls. There is no generic repository or permission package.

Sanctum first-party sessions use HttpOnly cookies, CSRF and credentialed CORS. Native password brokerage, signed verification and session/token revocation are retained. Platform and organisation roles are separate. Fortify is installed but its automatic routes are disabled; no parallel vendor authentication surface is exposed. Full MFA enrollment, per-session challenge and recovery are not implemented. A timestamp is not accepted as production MFA evidence.

Owner changes serialize on the organisation row. Independent PostgreSQL processes test competing owner removals, invitation acceptance and outbox claims. Audit writes share mutation transactions and ordinary SQL updates/deletes are rejected by a trigger. A database owner can alter that trigger; it is not tamper-proof storage. The scheduled PostgreSQL outbox uses skip-locked claims, recoverable leases, attempts/backoff and Horizon consumers. Invitation tokens are hashed in invitation rows and encrypted in short-lived outbox payloads. SMTP is at least once: a crash after SMTP acceptance can result in duplicate email.

The single Next.js application provides identity, workspace and platform review workflows. Workspace refreshes are aborted when superseded and tenant data is published together, preventing stale responses from presenting another selected organisation's controls. Backend policies remain the security boundary.

## Significant findings and fixes

| Severity | Incorrect behavior and importance | Fix | Actual verification |
| --- | --- | --- | --- |
| High | Cross-tenant claims lacked active A/B attack evidence. Guess-resistant IDs do not enforce isolation. | Explicit parent/nested membership, invitation and audit scoping with policies; preserved B state assertions. | Real PostgreSQL tests plus Chrome A-to-B GET/PATCH and nested-member attacks return 404; B remains unchanged. |
| High | Concurrent owner removal and platform suspension could leave no usable owner. | Organisation-row serialization, consistent sorted locks and active-owner invariants. | Independent-process PostgreSQL races and suspended-organisation regression pass. |
| High | Invitation relay/recovery and worker tenant separation were incomplete. | Transactional outbox, leases/retry/recovery, encrypted delivery secret, current-state rechecks and tenant cleanup in finally. | PostgreSQL concurrency, duplicate/retry/exception tests pass; scheduled Horizon delivery reaches real Mailpit during browser acceptance. |
| High | Outbox invitation resolution did not always constrain invitation to event organisation. | Require matching invitation ID and organisation; discard mismatched events without mail. | Tenant-mismatched event regression passes in Pest. |
| High | Audit coverage and ordinary mutation protection were incomplete. | Atomic sanitized audit events, scoped reads and PostgreSQL append-only trigger. | Audit authorization, rollback, sensitive-value and direct SQL mutation tests pass. |
| High | An MFA enrollment timestamp alone admitted production platform requests without a per-session challenge. | Block all platform requests outside local/testing until complete MFA exists; local bypass cannot override production lockout. | Production tests deny both missing and pre-existing enrollment timestamps, with bypass enabled. |
| High | Fortify package discovery exposed unversioned login/password/profile/2FA/passkey routes outside Vanora's account-status and platform controls. | Fortify::ignoreRoutes() during provider registration. | Actual route inspection confirmed removal; regression proves vendor route names absent and guarded API/Sanctum routes remain. |
| Medium | Optional platform review/approval reasons were unvalidated and malformed values could reach typed actions/audit storage. | Focused Form Request validates string/null and 500-character limit; sensitive transitions require a reason. | Array review reason and 501-character approval reason return 422; valid lifecycle cases still pass. |
| Medium | Login, registration and other auth endpoints shared Laravel's anonymous throttle bucket. Legitimate signup/login flows exhausted each other's budget. | Separate native throttle prefixes per sensitive operation. | Real throttle regression exhausts login while registration succeeds; browser registration/invitation/login flow passes without disabling limits. |
| Medium | PHPUnit-forced process values could leave Compose values in Laravel's server environment adapter. | Synchronize environment adapters before application bootstrap; assert actual test DB, drivers and Redis prefix. | Fresh full suite against vanora_test passes; CSRF tests explicitly activate native middleware rather than Laravel's testing bypass. |
| Medium | Invitation registration/login dropped the fragment or read the wrong API resource envelope. | Preserve fragment and unwrap Resource data. | Real unregistered recipient follows email, registers, signs in, verifies email and accepts the original invitation. |
| Medium | Workspace initial/stale selection and overlapping fetches could show obsolete data or controls. UI role names also differed from backend roles. | Derive a valid selection, abort old refreshes, gate rendering on matching tenant, publish data together and use actual catalogue roles. Add leave control. | Browser create/switch, viewer controls, role changes, ownership transfer, revoked membership and last-owner leave checks pass. |
| Medium | Windows bind I/O and shared development/build caches made verification unreliable; stale generated Next types caused a real failed check. | Project-owned native source snapshot and separate verification Next cache, with normal development restored afterward. | Complete frozen install/typecheck/lint/Vitest/build/browser pipeline exits 0. Development homepage responds 200 after its first cold compile. No volume removed. |
| Low | Platform selector's implicit label could not be located reliably after refreshed options. | Explicit label/id association and role-based browser locator. | Authorised real-browser review and approval pass. |

## Final automated results

| Check | Actual result |
| --- | --- |
| Composer validation | composer validate --strict: exit 0 |
| PostgreSQL test migration/seeding | Only vanora_test freshly migrated and seeded; exit 0. Development records preserved. |
| Pest | **46 tests, 242 assertions**, exit 0, 11.55 seconds in final run |
| Pint | **105 PHP files**, exit 0 |
| Larastan | **59 application files**, level 5, no errors, exit 0; no baseline exclusions added |
| Frontend locked installation | pnpm 10.24.0 --frozen-lockfile: exit 0 |
| TypeScript and ESLint | Both exit 0 |
| Vitest | **2 tests passed**, exit 0 |
| Production build | Next 16.1.1 build passed; 10 static pages generated, compilation 42 seconds |
| Real Chrome Playwright | **2 tests passed in 1.9 minutes**, exit 0; real Docker API/PostgreSQL/Redis/Horizon/Mailpit, no security mocks |
| OpenAPI | 3.1 local references and **43/43 Laravel operations** match; earlier Redocly schema lint valid with 51 nonfatal style warnings |
| GitHub workflow files | Both YAML and trigger/job/step structure checks pass locally; remote Actions execution has not run and is expressly permitted to remain pending |
| Git hygiene | git diff --check passed; no tracked .env, private key or auth.json files |

Backend was rerun after the final MFA and platform-validation fixes. Frontend production/browser acceptance was run after the UI/selector fixes. The last backend-only change strengthens reason validation; valid review/approval requests are exercised by backend lifecycle tests. Unrun remote checks are not represented as passes.

## Real-browser acceptance mapping

Two tests contain the following 15 required acceptance flows; these are workflow coverage entries, not 15 separate Playwright test cases.

| Flow | Evidence |
| --- | --- |
| 1. Register and verify email | Both specs; real Mailpit signed verification links |
| 2. Login and logout | identity.spec.ts; generic backend login controls also in Pest |
| 3. Create organisation | Both specs |
| 4. Switch organisations | organisation-security.spec.ts; profile value matches selected tenant |
| 5. Invite and deliver email | Organisation workflow; actual scheduled outbox/Horizon/Mailpit |
| 6. Accept invitation | Previously unregistered recipient; fragment retained across signup/login |
| 7. Manage membership | Dispatcher/admin role changes, suspend/reactivate/revoke |
| 8. Transfer ownership | Transfer to member and back; fresh permissions in both sessions |
| 9. Protect last owner | identity.spec.ts rejects owner leaving |
| 10. Recover password | Delivered reset link, new credential login |
| 11. Invalidate sessions | Old session returns 401 after reset; logout session expires |
| 12. Reject foreign tenant IDs | A cannot GET/PATCH B or mutate B's nested member; unchanged B asserted |
| 13. Cookie/CSRF security | HttpOnly session, no localStorage token, missing CSRF returns 419 |
| 14. Reject privileged access | Organisation credentials receive 403; no approval controls shown |
| 15. Review organisation | Authorised isolated local/testing platform fixture reviews and approves; production MFA lockout independently tested |

## Runtime evidence and preservation

All eight Vanora services started. API health and readiness returned 200 with ok/ready; readiness checks actual PostgreSQL and Redis. PostgreSQL 17 returned PostGIS 3.5.2 via PostGIS_Full_Version(); Redis returned PONG. Horizon reported running, and schedule:list showed the minute outbox relay. The invitation browser workflow waited for genuine scheduled delivery, proving relay, Horizon processing and Mailpit receipt. Web and Mailpit returned HTTP 200. The restored Windows development homepage initially exceeded a 45-second cold probe, then returned 200 after a logged 64-second first compilation; this was startup latency, not a passing first probe.

No Docker volume was removed and vanora was never freshly migrated. Only vanora_test was reset; browser data is isolated in vanora_e2e. The approved temporary stops of logistics-platform-horizon-1, logistics-platform-scheduler-1 and logistics-platform-platform-1 were reversed. Their original running state was restored; the unrelated Horizon container resumed its pre-existing restart loop, which was not modified.

Pinned installed core versions: Laravel 13.45.0, Fortify 1.44.0 (automatic routes disabled), Horizon 5.52.0, Sanctum 4.5.0, PHP 8.4 image, PostgreSQL 17/PostGIS 3.5.2, Redis 7.4.3, Node 24.11.1, Next 16.1.1, React 19.2.3, pnpm 10.24.0 and Playwright 1.65.2. Dependency lockfiles are retained.

## Commands and remaining production prerequisites

Use the verified PowerShell acceptance runner and daily commands in [README.md](../../README.md). The default runner uses the pinned Playwright Docker image; -UseInstalledChrome is an optional download-avoidance fallback. Test source, build output and database/Redis namespaces are separate from development. Test artifacts remain ignored.

Before production: implement and verify real MFA enrollment/challenge/recovery before unlocking platform routes; configure HTTPS/secure cookies, real mail delivery, least-privilege database/runtime credentials, backups/restore, monitoring/alerting, audit retention and external-provider policies. PostgreSQL RLS remains optional future defense in depth. These are launch prerequisites, not permission to bypass the enforced guard.

No mandatory Phase 02 blocker remains. Remote GitHub Actions execution and OpenAPI style cleanup remain disclosed follow-up work. Proceed to the explicitly approved Phase 03 scope only; no pricing, quotation, booking or dispatch functionality is approved here.
