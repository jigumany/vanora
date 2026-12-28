# Production deployment

## Scope and release gate

The production topology is [`compose.production.yaml`](../../compose.production.yaml). It builds versioned PHP and Next images, publishes only ports 80 and 443 from Caddy, redirects HTTP to HTTPS, and separates the ingress, application and data networks. PostgreSQL, Redis and ClamAV are on the internal data network. Mailpit and development bind mounts are absent. No production deployment was performed as part of Phase 08.

The example deliberately keeps `WEBSITE_PRODUCTION_PUBLICATION_ENABLED` and `WEBSITE_PRODUCTION_REVIEW_PUBLICATION_ENABLED` false. Do not change either until domain ownership, TLS coverage, website authorization and media scanning have passed the release checklist. Caddy provisions tenant custom-domain certificates on demand only after the API authorizes an exact verified, active domain whose tenant is approved and whose site is published.

## Provisioning and deployment

1. Create the host, firewall policy, DNS and secret-manager entries, including `TLS_ISSUER_EMAIL` and `WEBSITE_PLATFORM_DOMAIN`. Point inbound ports 80/443 to Caddy; Caddy obtains and renews certificates and persists them in its named data volume. Permit SSH only from the operations network. Docker-published ports bypass ordinary UFW rules, so apply and verify inbound filtering at the VPS provider firewall and in the host's Docker-aware packet-filter path. Do not expose Postgres, Redis, FPM, Horizon or ClamAV.
2. Install Docker Engine and the Compose plugin from Docker's official Ubuntu repository. Create a dedicated `vanora-deploy` account, authorize the deployment key, and grant only the access needed to run Docker deployments. Create `/opt/vanora/releases` owned by that account. Install the `aws` CLI and `age` tools used by `infrastructure/scripts/backup/backup-postgres.sh`. The scheduled backup unit runs under the already-authorized deployment account rather than adding another account to the root-equivalent Docker group.
3. Create `/etc/vanora/production.env` outside the repository, owned by root and readable only by the deployment group (for example, mode `0640`, group `vanora-deploy`). Supply the approved 40-character `VANORA_RELEASE` commit SHA, `APP_KEY`, HTTPS `APP_URL`, distinct Postgres and Redis credentials, verified mail credentials, `TLS_ISSUER_EMAIL`, the Sanctum host, and the platform domain suffix if you want fallback tenant subdomains. Store OpenAI and Mapbox keys only when those providers are approved. Create `/etc/vanora/backup.env` from [`infrastructure/backup.env.example`](../../infrastructure/backup.env.example), owned by root and readable by `vanora-deploy`; configure `BACKUP_BUCKET`, `BACKUP_AGE_RECIPIENT`, `BACKUP_KMS_KEY_ARN`, and scoped AWS credentials there. Keep the age private recovery identity off the application host. `compose.production.yaml` and the deploy script fail closed if essential values are missing.
4. Configure a protected GitHub Actions `production` environment with required reviewers and the narrowly scoped registry/SSH secrets described in the workflow. Set `DEPLOY_PATH` to `/opt/vanora` and `DEPLOY_ENV_FILE` to `/etc/vanora/production.env`. Manually dispatch `Approved production deployment` with the SHA of the checked-out source commit. Leave `previous_release` blank for the first deployment; on later deployments supply the currently deployed known-good SHA for application-only rollback. The deployment workflow first runs the backend and frontend quality workflows against that same commit and will not publish or deploy images unless both pass. It transfers the compose, ingress and deployment files from that checked-out commit into a SHA-specific release directory, then serializes deployment and refuses to overwrite already published commit-SHA image tags. After readiness succeeds, the deployment script atomically updates `/opt/vanora/current` for the scheduled backup service.
5. The workflow builds immutable API and web images, authenticates to the approved host, runs `infrastructure/scripts/deploy-production.sh`, applies migrations, updates services, and checks database/Redis/scanner readiness. A first deployment with no PostgreSQL data volume skips the not-applicable pre-migration backup; every later deployment creates and verifies encrypted database and media backups before migration. The script can restore prior application image references after a failed health check; it never automatically rolls database migrations back.
6. After the action succeeds, an operator must still run the public HTTPS smoke check, verify queue processing and email/scanner/MFA/domain controls, and record the release. Do not re-enable website publication without a separate reviewed security decision.
7. Keep the prior image tags for application rollback. Database rollbacks may be unsafe or lossy; forward-fix unless the migration's explicit down path has been reviewed and tested against a restored copy.

Example local configuration validation (dummy values only):

```sh
docker compose config --quiet
docker compose --env-file infrastructure/env.production.example -f compose.production.yaml config --quiet
```

Never put real environment values in command history, CI files, issue trackers or this repository. Keep both root-owned environment files outside source control and readable only by their required service groups. Install `vanora-backup.service` and `vanora-backup.timer` from the approved release, verify one successful backup and restore before enabling the timer. The manually dispatched workflow pauses on the repository's `production` environment; repository owners must configure required reviewers and prevent self-approval. This workflow is not authorization to deploy without a reviewed change.

## Image, storage and host operations

Persistent paths are Postgres data, Redis AOF, private API storage and ClamAV signatures. Back up private media separately from Postgres using encrypted object storage; the database backup alone is not a complete restore. Configure disk and memory alerts, patch Docker/host packages, rotate secrets on a documented schedule, and test an image rollback after every schema change.

External release prerequisites and current status are in the [production launch checklist](production-launch-checklist.md) and [Phase 08 ledger](../phases/phase-08-acceptance.md).
