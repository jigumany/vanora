# Testing strategy

Use Pest unit and feature tests. Integration tests that rely on PostGIS must use the configured PostGIS service; never silently substitute SQLite. Verify health/readiness, database extension support, Redis and queue behavior. Use Vitest for frontend units, plus strict TypeScript, ESLint and production builds. CI runs locked dependency installation and the same checks.
