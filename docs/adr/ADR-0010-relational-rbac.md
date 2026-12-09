# ADR-0010: Relational RBAC with Laravel policies

- Status: Accepted for the MVP
- Context: Vanora has separate platform and organisation roles, with context-specific membership roles and a small initial permission set.
- Decision: Use focused relational role/permission tables and Laravel authorization policies; do not use a universal super-admin bypass or a second permission package.
- Alternatives: Spatie Laravel Permission teams; hard-coded role checks; per-user permission booleans.
- Consequences: The schema keeps role scope explicit and avoids team-cache context leakage. The application owns assignment checks and cache invalidation; the current role seeder is idempotent.
- Revisit if custom roles or richer delegated administration materially increase complexity.
