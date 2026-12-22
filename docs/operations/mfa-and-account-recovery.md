# MFA and account recovery

## Enrollment and sign-in

Platform administrators, active organisation owners/administrators and members holding organisation `*.manage` capabilities must use TOTP. Enrollment is completed only after the server verifies a code. The setup response displays a QR and manual key once; the encrypted server secret is omitted from normal user resources. Save each generated recovery code securely. Codes are encrypted at rest, one-time, and replaced as a complete set when regenerated.

Password authentication rotates the session and clears any previous MFA assertion. Platform requests require a verified email, an enrolled factor, a matching user/security version in the current server session, and an assertion no older than 12 hours. TOTP replay is blocked under a locked database update. Recovery-code consumption is atomic. Attempts are rate limited by dedicated MFA namespaces. Password reauthentication protects recovery-code rotation and factor disablement. Privileged accounts cannot disable MFA while privileged.

## Lost authenticator process

1. Ask the user to use one unused recovery code. This completes a normal MFA challenge and preserves the factor.
2. If no code remains, open an incident/ticket and verify identity through a pre-existing, independently confirmed business contact. Do not rely on the email address or phone number supplied in the recovery request. Obtain approval from a second named operator.
3. From an audited interactive production console, use `php artisan platform:mfa-reset verified-user@example.org --operator=first@example.org --approver=second@example.org --ticket=SEC-1234`. After confirmation, both named operators enter their own fresh six-digit authenticator codes at hidden prompts. Both must be distinct, active, verified and enrolled platform super administrators; replayed, expired or invalid assertions fail closed. The command erases the factor and recovery codes, increments the security version, revokes all sessions/tokens and records the ticket plus both identities in an audit event. It creates no credentials and has no HTTP equivalent.
4. Notify the user through the independently verified channel. They must sign in, enroll a new authenticator and verify it before any privileged request is accepted. Close the incident only after checking the audit record and user confirmation.

Never reset MFA from an unauthenticated support form, by directly editing the database, or by setting an enrollment timestamp. If production console approval or independent identity evidence is unavailable, keep the account locked and escalate to the security owner.

The local development flow uses `/mfa`; production enrollment and recovery follow the same server rules. Production deployment and recovery procedures have not been exercised against a live account.
