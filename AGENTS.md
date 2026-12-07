# Instructions for future agents

## Product and phase
Vanora is a multi-tenant UK logistics SaaS and transport marketplace. Work only within the explicitly approved phase. Phase 01 supplies infrastructure and application foundations; do not start Phase 02 automatically.

## Repository structure
- `apps/api`: Laravel API, standard Laravel framework directories, future real capabilities under `app/Domains`.
- `apps/web`: the single Next.js App Router application.
- `packages`: shared packages only when a concrete need exists.
- `infrastructure`: Docker images and scripts.
- `docs`: product, architecture, ADR, API, engineering and phase records.

## Working rules
1. Read this file and relevant ADRs before changing implementation.
2. Inspect existing code and Git state first; change only what is needed.
3. Keep Laravel controllers thin. Use Form Requests, Resources and Policies when business endpoints exist. Prefer native Laravel; do not add generic repositories.
4. Add `app/Domains/<Capability>` only with a real capability. Keep business rules testable and out of UI code.
5. Tenant isolation requires explicit context, policies, scoped database operations and constraints. A global Eloquent scope alone is insufficient.
6. Store timestamps in UTC; use integer minor units and explicit currency for future financial values.
7. Use strict TypeScript, typed API boundaries and server-side first-party session authentication. Do not put browser auth tokens in localStorage.
8. Never commit secrets or `.env` files. Follow least privilege and validate external input.
9. Add automated tests for new business rules, run relevant quality checks, update phase docs and report actual results and unresolved issues.
10. Do not perform unrelated refactors or proceed to another phase without explicit approval.

## Docker commands
Use Docker Compose for runtime dependencies. From PowerShell: `Copy-Item .env.example .env`; `docker compose up -d`; `docker compose stop`; `docker compose build`; `docker compose exec api php artisan <command>`; `docker compose exec api composer <command>`; `docker compose exec api php artisan test`; `docker compose exec web pnpm test`. Do not use destructive volume removal for routine work.

## Definition of done
Scope is implemented, tests and quality checks have run, docs reflect actual behavior, secrets are absent, and the handoff states verification evidence and remaining work. Phase boundaries are mandatory.
