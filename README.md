# Vanora

Vanora is a UK-focused logistics SaaS and transport marketplace. This repository is the Phase 01 foundation: one Laravel API, one Next.js app and Docker Compose development dependencies. Product workflows are intentionally not implemented yet.

## Requirements

Install Git and Docker Desktop with its WSL2 engine enabled. No host PHP, Composer, Node.js, PostgreSQL or Redis installation is needed. PowerShell commands below work from the repository root.

## First start

```powershell
Copy-Item .env.example .env
Copy-Item apps/api/.env.example apps/api/.env
docker compose build
docker compose run --rm api composer install
docker compose run --rm api php artisan key:generate --show
docker compose up -d
docker compose exec api php artisan migrate
```

Copy the generated key into root `.env` as `APP_KEY`. Generate it once, not on restarts. The API currently has no business migrations.

## Daily commands

```powershell
docker compose up -d                 # start services; database data persists
docker compose stop                  # stop without removing data
docker compose build                 # rebuild images
docker compose exec api php artisan about
docker compose exec api composer require vendor/package
docker compose exec api php artisan migrate
docker compose exec api php artisan test
docker compose exec api ./vendor/bin/pint --test
docker compose exec api ./vendor/bin/phpstan analyse
docker compose exec web pnpm test
docker compose exec web pnpm typecheck
docker compose exec web pnpm lint
docker compose exec web pnpm build
docker compose logs -f api web horizon scheduler
Invoke-WebRequest http://localhost:8000/api/v1/health
Invoke-WebRequest http://localhost:8000/api/v1/ready
```

Avoid `docker compose down -v`: it removes persistent database volumes. Postgres and Redis are private to the Compose network. Local URLs: [web](http://localhost:3000), [API](http://localhost:8000/api/v1/health), [Mailpit](http://localhost:8025).

## Dependency locks

Commit `apps/api/composer.lock` and `apps/web/pnpm-lock.yaml`; routine installs use `composer install` and `pnpm install --frozen-lockfile`. The web service stores `node_modules` and pnpm's package store in named Docker volumes to avoid slow Windows bind-mount I/O.

See [development environment](docs/architecture/development-environment.md) and [Phase 01 record](docs/phases/phase-01-foundation.md) for current status and constraints.
