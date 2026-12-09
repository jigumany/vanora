# Testing strategy

Use Pest against real PostgreSQL/PostGIS and Redis, never SQLite substitutes. Feature tests use transactions; independent-process concurrency tests migrate and roll back only `vanora_test`. PHPUnit forces its environment, and `Tests/TestCase.php` synchronizes the server/environment adapters before Laravel boots so Compose defaults cannot leak into tests. Assert the actual database and Redis namespace. Dedicated CSRF tests use a non-testing application environment to exercise Laravel's real CSRF middleware.

Run the complete isolated acceptance pipeline from PowerShell:

```powershell
./infrastructure/scripts/verify-browser.ps1 -DockerContext desktop-linux
```

This uses pinned Docker browser/runtime images, a Linux-native source snapshot, separate verification build cache, `vanora_test`, `vanora_e2e` and separate Redis/Horizon prefixes. It temporarily stops Vanora application processes and restores normal development configuration in `finally`. Database volumes and development records are preserved. On a Windows machine with Chrome already installed, `-UseInstalledChrome` connects the Docker Playwright runner to a temporary headless Chrome profile and removes that process afterward; this optional fallback avoids downloading the large browser image. It does not require host Node or PHP. Do not run a second verification pipeline concurrently.

The pipeline validates Composer, migrates/seeds only the test database, runs all Pest tests, Pint, Larastan, frozen pnpm install, TypeScript, ESLint, Vitest, production build and real-browser acceptance. Security tests authenticate real A/B users and use implemented routes; do not mock policies, tenant middleware, database locking or native CSRF controls. Browser tests use real cookies, SMTP delivery through Mailpit and scheduled Horizon outbox consumers. The pre-enrolled platform fixture exists only in `vanora_e2e`; it does not implement MFA.

Check actual readiness, PostGIS, Redis, Horizon and scheduler separately using the README commands. The queue-connectivity unit test manually fires a Redis-populated job; real Horizon processing is independently demonstrated by invitation delivery during browser acceptance.

Validate local OpenAPI references/route parity and workflow YAML using the container-installed parser:

```powershell
docker compose exec -T api php artisan route:list --json > routes.json
docker compose exec -T web node /workspace/infrastructure/scripts/validate-contracts.mjs /workspace/routes.json
Remove-Item -LiteralPath routes.json
```

The parser checks OpenAPI 3.1 references, implemented method/path parity and workflow trigger/job/step structure; it is not a full GitHub Actions execution emulator. The earlier Redocly schema lint also passed, with 51 nonfatal style warnings. Remote workflow execution remains separately disclosed until observed.

Verified on 2026-12-09: Pest 46 tests / 242 assertions; Pint 105 files; Larastan 59 application files, no errors; Vitest 2 tests; both real Chrome Playwright tests; TypeScript, lint and production build passed.
