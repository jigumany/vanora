# Vanora

Vanora is a UK logistics SaaS and transport marketplace. The MVP is a modular Laravel API and one Next.js App Router application in a Docker Compose monorepo. Phase 02 implements identity, organisation membership, tenancy boundaries, invitations, RBAC, platform review, audit and an outbox. See [the Phase 02 report](docs/phases/phase-02-identity-tenancy.md) and [acceptance checklist](docs/phases/phase-02-acceptance.md) for verified status and blockers.

## Requirements

Install Git and Docker Desktop with its WSL2 engine enabled. Host PHP, Composer, Node.js, PostgreSQL and Redis are not required. Run these PowerShell commands from the repository root.

## First start

```powershell
Copy-Item .env.example .env
Copy-Item apps/api/.env.example apps/api/.env
docker compose build
docker compose run --rm api composer install
docker compose run --rm api php artisan key:generate --show
```

Copy the generated key into both the root Compose `.env` and `apps/api/.env` as `APP_KEY`; Compose supplies this variable to the application services. Keep both files local; neither is committed. Generate the key once. Then start and initialize:

```powershell
docker compose up -d
docker compose exec api php artisan migrate --force
docker compose exec api php artisan db:seed --force
```

The seeder creates role and permission definitions; it does not create administrator credentials. PostgreSQL and Redis have named persistent volumes. `docker compose stop` preserves their data. Never use `docker compose down -v` for routine development.

## Daily commands

```powershell
docker compose up -d
docker compose stop
docker compose build
docker compose exec api php artisan about
docker compose exec api php artisan migrate --force
docker compose exec api composer validate --strict
docker compose exec api php artisan test --compact
docker compose exec api ./vendor/bin/pint --test
docker compose exec api ./vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec web pnpm install --frozen-lockfile
docker compose exec web pnpm typecheck
docker compose exec web pnpm lint
docker compose exec web pnpm test
docker compose exec web pnpm build
docker compose logs -f api web horizon scheduler
Invoke-WebRequest http://localhost:8000/api/v1/health
Invoke-WebRequest http://localhost:8000/api/v1/ready
```

Feature tests are pinned by `phpunit.xml` to PostgreSQL database `vanora_test`; they must never reset `vanora`. Independent-process concurrency tests use the public schema of `vanora_test`. The acceptance workflow prepares this dedicated database before running the suite. Before a local suite run, prepare the test database explicitly:

```powershell
docker compose exec -e DB_DATABASE=vanora_test -e APP_ENV=testing api php artisan migrate:fresh --force --seed
docker compose exec api php artisan test --compact
```

The first command is destructive only to the isolated `vanora_test` database. Confirm its target with `docker compose exec -e DB_DATABASE=vanora_test -e APP_ENV=testing api php artisan db:show` before running it. Do not run `migrate:fresh` against the development database.

## Services

- Web: [http://localhost:3000](http://localhost:3000)
- API health: [http://localhost:8000/api/v1/health](http://localhost:8000/api/v1/health)
- API readiness: [http://localhost:8000/api/v1/ready](http://localhost:8000/api/v1/ready)
- Mailpit: [http://localhost:8025](http://localhost:8025)
- Registration: [http://localhost:3000/register](http://localhost:3000/register)
- Login: [http://localhost:3000/login](http://localhost:3000/login)
- Workspace: [http://localhost:3000/app](http://localhost:3000/app)

The current browser session model uses Sanctum stateful cookies, CSRF and credentialed CORS; browser tokens are not stored in localStorage. PostgreSQL and Redis are internal-only. Web dependencies and pnpm package data use named volumes to reduce Windows bind-mount I/O. Compose points pnpm at `/pnpm/store`; keep the store setting when running pnpm commands inside the web container. PHPUnit forces its test environment values so Compose local settings cannot leak into tests. Use a Docker context that can reach Docker Desktop's WSL2 engine.

### Optional operational demo data

Phase 03 catalogue seeders run in local/testing; fictional operational fixtures are opt-in. Set `VANORA_SEED_OPERATIONAL_DEMO=true` and `VANORA_DEMO_OWNER_EMAIL` to an existing verified development account, then run `docker compose exec api php artisan db:seed --class=PrestonOperationsSeeder`. It creates dedicated `vanora-preston-demo` and `vanora-isolation-demo` organisations, illustrative Preston depot/coverage/fleet/workforce/schedules and a missing-document requirements example. It creates no real personal documents or reusable demo passwords and only fills absent records in the reserved demo tenant. Never enable the flag in production. Sample vehicle notes mark capacities as fictional estimates; do not use them for actual operational decisions.

Compliance documents use the private `compliance` filesystem. Tenant metadata viewing, upload, review, requirement configuration and download are separately permissioned. The production API rejects uploads with 503 until malware scanning is integrated; platform administration remains locked outside local/testing pending real per-session MFA and recovery.

## Complete acceptance verification

```powershell
./infrastructure/scripts/verify-browser.ps1 -DockerContext desktop-linux
# Optional fallback if Chrome is already installed:
./infrastructure/scripts/verify-browser.ps1 -DockerContext desktop-linux -UseInstalledChrome
```

The pipeline runs backend, frontend, build and real-browser checks in an isolated Linux-native snapshot. It uses `vanora_test` and `vanora_e2e`, separate Redis namespaces and a separate Next build cache. It restores normal development containers afterward, including on failure. It does not remove database volumes or reset `vanora`. Avoid running it concurrently with another verification run. The default browser runs in the pinned Playwright Docker image; the optional Windows Chrome fallback requires no host PHP or Node.

```powershell
docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Atc "SELECT PostGIS_Full_Version();"'
docker compose exec redis redis-cli ping
docker compose exec api php artisan horizon:status
docker compose exec api php artisan schedule:list
```

## Documentation and phase status

See [development environment](docs/architecture/development-environment.md), [identity and access](docs/architecture/identity-and-access.md), [audit and outbox](docs/architecture/audit-and-outbox.md), and [Phase 02 acceptance](docs/phases/phase-02-acceptance.md). On 2026-12-09, the backend passed 46 tests / 242 assertions, Pint and Larastan passed, and frontend TypeScript, ESLint, Vitest (2 tests), production build and both real Chrome browser tests passed. Browser acceptance covers cookies/CSRF, invitation delivery, tenant isolation, membership/ownership, platform review and password recovery.

Phase 03 implementation status and verification evidence are tracked in [the Phase 03 acceptance ledger](docs/phases/phase-03-acceptance.md). The [transport operations overview](docs/architecture/transport-operations.md) links the catalogue, geographical coverage, fleet, workforce, availability and compliance boundaries. The [OpenAPI document](docs/api/openapi.yaml) lists implemented routes; unlisted future operations are not advertised as live endpoints.

Phase 04 inventory, capacity, routing, pricing and quotation workflows are complete and tracked in [the Phase 04 acceptance ledger](docs/phases/phase-04-acceptance.md). Provider rate cards and issued quotation revisions are versioned; customer acceptance does not create a booking or payment. Local isolated acceptance passed; live routing credentials and production MFA/recovery remain production launch prerequisites.

Full MFA enrollment, per-session challenge and recovery remain a production launch prerequisite. Platform administration is blocked outside local/testing, including accounts with old enrollment timestamps. Phase 03 is authorised once the Phase 02 handoff is complete; it does not authorise production deployment. Remote GitHub Actions has not been executed; local workflow YAML/structure validation passed.

Phase 05 implements accepted-quotation bookings, provider scheduling, PostgreSQL-backed resource reservations, manual dispatch, driver fulfilment, booking amendments and manual payment records. See [Phase 05 architecture](docs/phases/phase-05-booking-dispatch.md) and its [acceptance ledger](docs/phases/phase-05-acceptance.md). This phase does not approve production deployment.

## Phase 06 AI-assisted inventory recognition

Phase 06 adds private, human-reviewed inventory recognition for quote requests. Recognition does not set prices, certify capacity, issue quotations, or create bookings. See the [Phase 06 acceptance ledger](docs/phases/phase-06-acceptance.md), [inventory recognition architecture](docs/architecture/inventory-recognition.md), and [OpenAPI contract](docs/api/openapi.yaml). Configure the `INTELLIGENCE_*` values in `.env` for local use; the deterministic fake provider is local/test only. Production recognition remains blocked until malware scanning, provider credentials/model, privacy review, and budget configuration are complete. Run the isolated acceptance workflow above to verify changes; never remove Docker volumes or reset `vanora`.

## Phase 07 commercial website

Phase 07 adds the shared host-resolved branded website, approved Man with a Van template, customer quote and account journeys, website/media management, secure customer documents and outbox quotation notifications. See the [Phase 07 acceptance ledger](docs/phases/phase-07-acceptance.md), [operator guide and local preview setup](docs/phases/phase-07-commercial-mvp.md), [website architecture](docs/architecture/branded-websites.md), and [customer experience architecture](docs/architecture/customer-experience.md). Local preview requires an exact `WEBSITE_PREVIEW_HOSTS` hostname-to-organisation-public-ID mapping. `WEBSITE_PRODUCTION_PUBLICATION_ENABLED` defaults to false; production website publication and media approval remain locked pending production security acceptance and malware scanning. Do not use the local deterministic AI provider or test mail transport in production.
