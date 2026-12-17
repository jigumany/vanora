# ADR-0032: Intelligence budgets, retention, and operations

Status: Accepted for Phase 06

## Decision

Reserve per-organisation monthly and global daily analysis-count and estimated-cost budgets in locked database rows. Record token/image counts and estimated costs after success and terminal failure. Enforce asynchronous retries, stale-job recovery, configured raw/derivative/result retention, and a daily cleanup command. Platform operations expose aggregate operational measures and catalogue aliases only, behind verified MFA and explicit platform permissions.

## Consequences

Budget reservations are concurrency-safe and cost estimates may differ from provider invoices. Retention windows are configuration, while backup expiration must be governed by infrastructure policy. Live provider credentials are not needed for deterministic acceptance tests.
