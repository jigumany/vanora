# Environment configuration reference

Use `.env.example` for development defaults and `infrastructure/env.production.example` for the production Compose template. The production template is intentionally incomplete: inject unique secrets through an approved secret manager and never commit a populated file. Run `docker compose -f compose.production.yaml config --quiet` with the production environment loaded before deployment.

| Purpose | Variables | Notes |
|---|---|---|
| Application | `APP_ENV`, `APP_DEBUG`, `APP_KEY`, `APP_URL`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS` | Production requires HTTPS, a generated key, exact allowed origins and `APP_DEBUG=false`. |
| PostgreSQL | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_SSLMODE` | Production database is private to the Compose network; use a unique secret and managed encrypted storage. |
| Redis and jobs | `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `REDIS_PREFIX`, `QUEUE_CONNECTION`, `HORIZON_PREFIX` | Redis is private; isolate prefixes for test processes and environments. |
| Session and mail | `SESSION_DRIVER`, `SESSION_SECURE_COOKIE`, `SESSION_SAME_SITE`, `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS` | Configure authenticated sender-domain DNS and delivery/bounce monitoring before sending customer mail. |
| Malware scanning | `CLAMD_HOST`, `CLAMD_PORT`, `CLAMD_TIMEOUT_SECONDS`, `MALWARE_SCAN_QUEUE` | Production uses the real internal ClamAV service. Scanner errors fail closed; queue health and signatures need monitoring. |
| MFA | `MFA_SESSION_MAX_HOURS` | Sets maximum privileged per-session MFA freshness. Do not disable the platform MFA middleware. |
| AI recognition | `INTELLIGENCE_PROVIDER`, `OPENAI_API_KEY`, `OPENAI_API_ENDPOINT`, `INTELLIGENCE_MODEL`, `INTELLIGENCE_TIMEOUT_SECONDS`, `INTELLIGENCE_MAX_ATTEMPTS`, `INTELLIGENCE_CIRCUIT_FAILURE_THRESHOLD`, `INTELLIGENCE_CIRCUIT_OPEN_SECONDS`, `INTELLIGENCE_*_LIMIT`, `INTELLIGENCE_*_RETENTION_DAYS` | Use an approved provider/model and budget. Fake provider is local/test only. Manual customer-confirmed inventory is the fallback. |
| Routing | `ROUTING_PROVIDER`, `MAPBOX_ACCESS_TOKEN`, `MAPBOX_DIRECTIONS_URL` | Use verified road routing. An unavailable provider must use the documented manual route workflow, never straight-line substitution. |
| Website security | `WEBSITE_PRODUCTION_PUBLICATION_ENABLED`, `WEBSITE_PRODUCTION_REVIEW_PUBLICATION_ENABLED`, `WEBSITE_PREVIEW_HOSTS` | Leave production publication gates disabled until scanner, domain and launch acceptance is recorded. |
| Backup | `BACKUP_BUCKET`, `BACKUP_AGE_RECIPIENT`, `BACKUP_KMS_KEY_ARN`, `AGE_IDENTITY_FILE` | Inject workload identity and recovery identity securely. The age private identity must remain separate from the application host and bucket. |
| Deployment | `VANORA_RELEASE`, `TLS_ISSUER_EMAIL`, `WEBSITE_PLATFORM_DOMAIN`, `VANORA_DEPLOY_HOST`, `VANORA_DEPLOY_USER`, `VANORA_DEPLOY_PATH`, `VANORA_DEPLOY_SSH_KEY` | `VANORA_RELEASE` is the approved 40-character source commit SHA. Workflow refuses overwriting a published SHA tag and requires a protected GitHub `production` environment with human reviewers and SSH host key pinning. `TLS_ISSUER_EMAIL` configures ACME renewal notices. `WEBSITE_PLATFORM_DOMAIN` enables optional `{organisation-slug}.<domain>` fallback hostnames after the platform wildcard DNS is configured. |

Other framework configuration follows `apps/api/config/*.php`. Review that configuration together with the environment examples when adding a new external dependency. Empty credentials mean that integration is unavailable; tests use deterministic fakes and do not imply live service acceptance.

`WEBSITE_PREVIEW_HOSTS` is an exact JSON map from a `.localhost` hostname to an organisation public ID. It is honored only outside production and may render draft content from an active organisation with `noindex` metadata for local review, even before production verification. Do not map customer domains here. A preview does not publish a site, authorize a production hostname, or enable TLS issuance.
