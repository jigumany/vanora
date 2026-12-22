# Vanora workstation migration

Status: WIP migration checkpoint prepared; encrypted database/media backups are in the old laptop's temp directory and must be transferred securely before that directory is cleaned. GitHub remote remains outstanding. This document is not Phase 08 acceptance.

## Repository checkpoint

- Repository URL: none is configured in this working copy (`git remote -v` returned no entries).
- Branch: `wip/phase-08-completion`.
- Checkpoint commit: `wip: preserve Phase 08 implementation for workstation migration` (the commit ID is in the Git history and final handover; embedding a commit's own ID in its tree would change that ID).
- Base commit: `1bfd4b1` (accepted Phase 07 baseline).
- The approved V12 prototype, `docs/design/man-with-a-van-v12.html`, is already tracked. No external prototype assets were found under `docs/design`.
- The checkpoint includes the Phase 08 Laravel, Next.js, Docker, security, migration, seeder, test, workflow and documentation changes, plus this migration handover and the Phase 08 acceptance ledger.

## Software for the new laptop

- Git for Windows.
- Docker Desktop with the WSL 2 backend and Linux containers enabled.
- PowerShell 7 recommended for the staged verifier (the Docker preflight was made compatible with Windows PowerShell 5, but that compatibility run hit a Docker engine timeout).
- `age` for future off-site backups (the one-time workstation archives prepared below use AES-256-GCM and the included PowerShell decrypt helper).
- A modern browser. Host Node.js and PHP are not needed for normal Compose development.

## Clone and branch

Create a new repository on GitHub with **Private** visibility. Do not initialize it with a README, license or `.gitignore`, because this project already has a Git history. Copy its SSH or HTTPS URL. No GitHub remote is configured in this working copy.

After the repository owner approves publishing this branch, add the remote and push:

```powershell
git remote add origin <private-repository-url>
git push --set-upstream origin wip/phase-08-completion
```

On the new laptop, clone and check out the branch:

```powershell
git clone <private-repository-url> vanora
Set-Location vanora
git fetch origin
git switch --track origin/wip/phase-08-completion
```

If the repository is initialized from this workstation instead, the exact push command is `git push --set-upstream origin wip/phase-08-completion`. Do not push until the repository owner explicitly approves it. This workspace currently has no remote.

## Environment configuration

Copy the templates on the new laptop:

```powershell
Copy-Item .env.example .env
Copy-Item apps/api/.env.example apps/api/.env
```

Create a new local `APP_KEY` with `docker compose run --rm --no-deps api php artisan key:generate --force` after the API image and dependencies are available. Set unique local PostgreSQL and demo account passwords in the ignored environment files. Keep `.env`, `apps/api/.env`, credentials, API keys and MFA recovery codes out of Git and ordinary chat or email.

For a seeded local demo, set `VANORA_SEED_OPERATIONAL_DEMO=true` in root `.env`, set the owner/driver/customer account emails and unique passwords, and configure a `.test` super-admin identity plus a unique password in `apps/api/.env`. The optional AI and routing provider credentials may stay unset for the deterministic local providers. Do not copy production credentials to a development machine.

For restoring the existing database, preserve the matching app key and account credentials via an approved secure channel if existing encrypted sessions, logins or MFA continuity matter. If those values cannot be transferred, rotate local passwords and re-enroll MFA through the documented account recovery process; do not copy secret values into Git.

## Docker setup and database

Start the new development stack after Docker Desktop is running:

```powershell
docker context use desktop-linux
docker compose up -d --wait
docker compose exec api php artisan migrate --force
```

The current development database is unique and should be backed up before this laptop is retired. A read-only inspection found 2 organisations, 8 users, 3 quote requests and 5 audit events in the `vanora` database; the API private storage held 11 files (3,676 bytes) at inspection time. These are aggregate counts only; no records or media were copied into this repository. The current named volume is `vanora_postgres_data`.

Encrypted migration backups were prepared on the old laptop using AES-256-GCM. The output folder is recorded in `%TEMP%\vanora-migration-latest-path.txt`; it contains `vanora-database.dump.gcm`, `vanora-private-media.tar.gz.gcm`, `SHA256SUMS`, and a separate local `recovery.key`. The key value is not included in the repository. Move it into an approved password manager/secure channel before transferring the encrypted files; do not copy the entire temp folder as-is. The plain database/media source archives were removed after the authenticated round trip. The decrypt helper and checksum verification were exercised on the media archive; database ciphertext was authenticated during its in-memory round trip. No transfer destination has been configured yet. Keep the old `vanora_postgres_data` volume intact until the encrypted files are copied to the new machine and restored successfully.

1. Copy only the two `.gcm` archives and `SHA256SUMS` to a protected transfer destination. Keep `recovery.key` separate and store it in an approved password manager or secure channel; do not place it in Git or alongside the transfer copy.
2. On the new laptop, install PowerShell 7 and use [the decrypt helper](../../scripts/decrypt-workstation-backup.ps1) with the separately transferred key to decrypt into a protected temporary directory. The database archive is a PostgreSQL custom-format dump; the media archive contains `private` and `public` storage.
3. Restore into a new Vanora PostgreSQL volume and private storage. Apply any migrations, then verify tenant/account/quote/audit counts and media access before retiring the old laptop.

Do not restore into an existing populated database. Do not remove old containers or volumes until restore has been confirmed. If Docker cannot be used to create the backup, leave the original Docker volumes untouched and keep this backup task open.

If the old database is intentionally not transferred, use only a blank database and seed fictional demo data:

```powershell
docker compose exec api php artisan migrate --force
docker compose exec api php artisan db:seed --force
```

Do not run `migrate:fresh` against `vanora`.

## Local hosts and application access

The supported local preview hostname is `mva.localhost`; modern browsers resolve it without a hosts-file entry. The preview mapping in root `.env` must contain the Preston demo tenant's public ID. Do not publish this draft tenant or configure production DNS.

- Demo website: [http://mva.localhost:3000/](http://mva.localhost:3000/)
- Web login: [http://localhost:3000/login](http://localhost:3000/login)
- Platform console: [http://localhost:3000/platform](http://localhost:3000/platform)
- MFA: [http://localhost:3000/mfa](http://localhost:3000/mfa)
- Organisation workspace: [http://localhost:3000/app](http://localhost:3000/app)
- Customer bookings: [http://localhost:3000/bookings](http://localhost:3000/bookings)
- API health: [http://localhost:8000/api/v1/health](http://localhost:8000/api/v1/health)
- Mailpit: [http://localhost:8025/](http://localhost:8025/)

Local account emails are `admin@vanora.test`, `owner@manwithavan.test`, `driver@manwithavan.test` and `customer@manwithavan.test`. Passwords are in the ignored local environment files only; use `docs/operations/local-demo-access.md` for variable names. Platform administrator and owner actions require MFA. Save recovery codes in a password manager.

To provision local accounts without overwriting an existing password, configure local environment values and run:

```powershell
docker compose exec api php artisan db:seed --class=AccessControlSeeder
docker compose exec api php artisan db:seed --class=SuperAdminSeeder
docker compose exec api php artisan db:seed --force
```

The `SuperAdminSeeder` only provisions its explicitly configured `.test` identity in local/testing. It does not authorize production provisioning.

## Phase 08 verification still outstanding

Phase 08 is not accepted. The isolated API suite passed 201 tests and 1,199 assertions on the old workstation. The staged runner passed Stage 1 but stopped at Stage 2 because ClamAV/PostgreSQL startup was resource constrained. The frontend suite passed typecheck, lint and 11 unit tests before a later hook-dependency edit, which must be rerun. Remaining acceptance includes the final full backend rerun, current frontend checks, isolated Playwright workflows, security/media/tenant checks, performance benchmark, production API and web image builds, encrypted restore exercise, source hygiene, and restored demo-account browser checks. See `docs/phases/phase-08-acceptance.md` and `docs/operations/phase-08-verification-evidence.md`.

## Secure transfer checklist

- [ ] Create or identify the private GitHub repository; inspect its visibility and access list.
- [ ] Approve the first push from `wip/phase-08-completion` only after review.
- [ ] Transfer current root `.env` and `apps/api/.env` values only through an approved password manager/secure channel, or rotate credentials and regenerate the app key.
- [ ] Store `recovery.key` in an approved password manager/secure channel, separate from the encrypted archives.
- [x] Create encrypted PostgreSQL and media backups outside Git and record SHA-256 checksums in the temp folder listed above.
- [ ] Move the encrypted files and recovery key to separate approved secure locations before Windows cleans the temp folder.
- [ ] Restore to the new laptop and verify tenant, account, quote, audit and media counts before retiring the old machine.
- [ ] Complete the remaining Phase 08 acceptance gates on the higher-memory machine; do not start Phase 09.
