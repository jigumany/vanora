# Phase 08 verification handover evidence

This is a work-in-progress checkpoint record, not a Phase 08 acceptance result.

## Evidence collected on 2026-12-22

- Full backend suite: **201 passed, 1,199 assertions** after a fresh migration of the isolated `vanora_test` database. The development database was not reset.
- Frontend: typecheck, lint and **11 unit tests passed** before the final `useCallback` dependency cleanup in `apps/web/src/app/platform/page.tsx`; rerun these checks on the new workstation.
- Stage 1 of `infrastructure/scripts/verify-browser.ps1`: **passed**, including Docker/Compose, readiness, migrations, demo seeding, storage checks, Redis, prototype dependencies, `vanora_postgres_data` inspection and Caddy validation.
- Full staged acceptance: **blocked at Stage 2**. PostgreSQL and ClamAV startup exceeded health-check limits under low host memory. The separate backend suite was run successfully after the scanner became available.
- Windows PowerShell 5 preflight compatibility: argument handling no longer fails on missing `ProcessStartInfo.ArgumentList`; the attempt then timed out waiting for Docker's engine check. PowerShell 7 passed Stage 1 in the full runner.
- Application recovery: PostgreSQL, Redis, ClamAV, API and web containers were started again. API health later returned HTTP 200. The website request continued timing out during slow Next.js startup. Horizon and scheduler are paused to conserve memory and should be restarted on the higher-memory workstation.
- Migration backup preparation: a custom-format PostgreSQL dump and private/public media archive were created, AES-256-GCM encrypted outside Git, checksum-listed, and their plaintext temporary source files removed. The included decrypt helper authenticated/decrypted the media archive and the encrypted checksums matched. The recovery key is a separate local temp file; its value is not recorded here. Transfer to a secure destination and full database restore remain outstanding.
- Source hygiene `git diff --check` passed before the final preflight compatibility edit; rerun as part of the full acceptance suite.

## Outstanding gates

The failed staged run did not verify the latest full backend suite, current frontend checks, browser workflows, performance benchmark, production image builds, encrypted restore, final source hygiene, or restored demo-account browser journey. No Phase 08 completion commit was created. Preserve the original database volume until its data and private/public media have been encrypted and restored on the new workstation.
