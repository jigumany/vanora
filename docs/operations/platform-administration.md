# Platform administration and access

## Local super administrator

The development-only `SuperAdminSeeder` creates an account only in `local` or `testing`. Configure `VANORA_SUPER_ADMIN_NAME`, a `.test` `VANORA_SUPER_ADMIN_EMAIL` and a unique password of at least 20 characters in the ignored `apps/api/.env` file. The explicitly configured fictional local identity is marked email verified so its platform access can be exercised; production provisioning requires a real verified account and cannot be seeded. Do not put the password in the repository or compose command line. If the app service has already been created, recreate only that service so Compose passes the optional env file: `docker compose up -d --force-recreate api`.

Prepare access catalogues and then provision:

```powershell
docker compose exec api php artisan db:seed --class=AccessControlSeeder
docker compose exec api php artisan db:seed --class=SuperAdminSeeder
```

The seeder is idempotent, never changes an existing password or profile, and marks only its configured local `.test` identity verified. Sign in at `http://localhost:3000/login`, complete MFA at `/mfa`, then open `http://localhost:3000/platform`.

Use the normal password-reset flow at `/forgot-password` and read the local reset email in Mailpit to reset a development password. The account seeder intentionally will not reset it. Keep development accounts and database contents fictional.

## Production administrator provisioning

There is no public administrator-creation endpoint and the local seeder refuses production. An administrator candidate must first obtain an account through the approved identity and email-verification process, enroll MFA, and complete a separate identity review. Two distinct active, verified platform super administrators must approve the change using their own fresh authenticator codes and an approved ticket. The codes are entered through hidden interactive prompts, checked with replay protection, and never included in command arguments or audit metadata. An authorized operator then uses an interactive production console:

```sh
php artisan platform:grant-super-admin verified-user@example.org --operator=operator@example.org --approver=approver@example.org --ticket=SEC-1234
```

The command confirms the target interactively, refuses unverified or un-enrolled accounts, creates no password, and records both approving identities and the approval reference in the audit log. Protect production console access with host IAM, just-in-time access, session recording and a peer-reviewed ticket. Maintain at least three enrolled super administrators so the recovery procedure remains available if one factor is lost. The CLI command is a privileged operator control; access to the host is part of the security boundary.

## Roles, suspension and review

Platform access uses existing platform permissions. The web interface is not an authorization boundary: every platform endpoint checks its permission and the current session's MFA version. The console provides organisation search/filter/pagination, verification transitions and reasons, membership and limited account views, bookings without contact addresses, publication status, failed AI summaries, aggregate operations health and audit history. No unrestricted impersonation is available.

Suspending an administrator or revoking a platform role removes database sessions and API tokens. MFA reset requires two other active super administrators and their fresh authenticator codes; it clears the lost factor, revokes sessions, increments the MFA version, and requires new enrollment. Security version changes invalidate prior MFA assertions. Investigate audit records by correlation ID, subject ULID, action and UTC timestamp.
