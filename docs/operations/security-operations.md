# Security operations and incident response

## Daily controls

- Keep `APP_DEBUG=false`, secrets in the deployment secret manager, TLS on every public host, and Postgres/Redis/FPM/Horizon/ClamAV private. Confirm `/up` and `/ready`; readiness includes Postgres, Redis and a real ClamAV stream scan.
- Review failed jobs, outbox delivery, scanner failures, AI failure categories, recorded backup age/status, storage use, host disk/memory, certificate expiry and authentication/security audit events. A successful backup is recorded only after both encrypted remote objects are confirmed; a failed run records a generic failure category. The protected platform dashboard provides a current application summary; production paging and external monitoring still need an approved destination.
- Review dependency/image advisories, apply security updates through a release, and rotate exposed or scheduled credentials. Never copy request bodies, photos, contact details, passwords, tokens or MFA values into tickets or logs.
- Preserve correlated request IDs in API logs and report them with UTC time and a public resource ID. Audit events filter secret-like metadata keys recursively.

## Incident response

1. Open an incident with UTC start, reporter, affected system and severity. Do not include secrets or customer addresses in the incident title.
2. Contain: suspend affected users/organisations, revoke platform roles/tokens/sessions, disable a provider key, close public publication, or isolate the implicated service. Keep evidence and audit history.
3. Preserve encrypted backups and relevant request IDs, outbox/failed-job IDs, scanner result category and release/image digest. Do not export raw images or personal data unless the incident lead authorizes it.
4. Assess tenant scope, personal-data exposure, integrity, safety, financial and service impact. Escalate to the security/privacy owner and follow the legal/privacy notification decision process; this runbook does not decide UK legal reporting deadlines.
5. Recover from a verified clean image and isolated restore, rotate credentials, re-enable functionality behind the existing gate, and verify tenant separation, MFA and scanner behavior.
6. Record decisions, evidence locations, notifications, owner, corrective tasks and a no-blame retrospective. Test the runbook at least annually and after material infrastructure changes.

## Security boundaries

The API uses explicit membership/permission scoping, per-session MFA version checks, role policies, input validation, immutable audit records and private media disks. Clean scanning is required before image derivative preparation, AI, compliance verification/download, website media approval and public website media delivery. Scanner unavailability or unknown responses remain quarantined. Headers include nosniff, frame denial, a restrictive referrer policy and browser feature restrictions. Formal penetration testing and legal certification have not been performed.
