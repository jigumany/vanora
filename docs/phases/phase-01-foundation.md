# Phase 01: Enterprise project foundation

## Implemented
- Monorepo directories, Docker Compose services and PHP/Nginx configuration.
- Laravel API manifest and health/readiness route definitions.
- PostgreSQL/PostGIS integration and queue verification test definitions.
- Next.js App Router source, responsive development homepage and typed readiness client.
- OpenAPI contract, architecture decisions, product and engineering documentation, CI workflow.

## Verification status (2026-12-07)
- `docker compose config --quiet` passed and `docker compose up -d --build` built and started all required services. Final `docker compose ps` showed API, Nginx, web, PostgreSQL, Redis and Mailpit healthy; Horizon and scheduler running.
- Docker Engine 29.9.3 and Compose 5.7.0. The existing PostgreSQL named volume survived Docker Desktop and WSL recovery; no volume was removed.
- PostgreSQL 17/PostGIS 3.5.2 and Redis 7.4.3 are healthy. `PostGIS_Full_Version()` returned PostGIS 3.5.2 / PostgreSQL 17; Redis `PING` returned `PONG`.
- `GET /api/v1/health` returned `{"status":"ok"}` and `/api/v1/ready` returned `{"status":"ready"}`. Laravel migrations completed (`Nothing to migrate`).
- Horizon’s official config was missing; published `config/horizon.php`. `horizon:status` reported running; `horizon:supervisors` showed `supervisor-1` consuming `redis:default`; `Tests\\Support\\QueueVerificationOperation` completed and wrote its Redis cache result.
- Sent a test email through Laravel; Mailpit reported one message for `dev@vanora.local` with subject `Vanora Mailpit verification`. Mailpit UI/API is available on port 8025.
- Backend: `composer validate --strict` passed; Pest passed 6 tests / 9 assertions against Postgres and Redis; Pint passed on 33 files; Larastan level 5 reported no errors.
- Frontend: locked pnpm install completed (393 packages; subsequent install completed in 3.9 seconds using the named store volume). `http://localhost:3000` returned HTTP 200 and included the Vanora homepage heading. TypeScript passed; ESLint passed without warnings after config cleanup; Vitest passed 2 tests; isolated `next build` completed successfully with `/` and `/_not-found` routes.
- Added the named `web_pnpm_store` volume, set pnpm’s explicit store path, enabled init for the web container, replaced the compile-triggering HTTP healthcheck with a TCP listener check, capped the homepage’s backend readiness request at 5 seconds, and widened API/Nginx healthcheck intervals/timeouts for slow Windows bind-mount startup. PHP OPcache revalidation is set to 2 seconds for hot reload with fewer filesystem stats.
- Local `.env` and `apps/api/.env` are ignored by Git; example files contain placeholders only. Neither local environment file nor generated pnpm/TypeScript caches are included in the Phase 01 commit.
- CI workflows were reviewed and the backend workflow’s PHP extension syntax was corrected. `actionlint` is not installed in the local environment, so GitHub Actions itself was not executed locally; the workflows will run on GitHub Actions.

## Decisions
See ADR-0001 through ADR-0008. Laravel 13/PHP 8.4 and Next 16/Node 24 are compatible. Stable Horizon 5.52 is used because the Horizon 6 line is not stable in package metadata, while Horizon 5.47+ supports Laravel 13. Container tags are pinned.

## Unresolved
- GitHub-hosted workflow execution remains pending a push or pull request; `actionlint` was unavailable locally.
- No product capabilities from Phase 02 are implemented.

## Acceptance
**Complete.** All local Phase 01 acceptance criteria passed. The only external verification pending is execution of the GitHub Actions workflows after a push or pull request. Phase 01 is ready for review; do not start Phase 02 until explicitly approved.
