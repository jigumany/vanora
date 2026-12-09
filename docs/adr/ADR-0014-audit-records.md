# ADR-0014: Audit records and retention

- Status: Accepted for the MVP
- Context: Privileged and tenant mutations need an attributable history without adopting event sourcing.
- Decision: Store append-only audit events with actor, organisation, action, subject, correlation ID, sanitized before/after data, reason and timestamp. Write the event in the same transaction as the corresponding mutation. Scope tenant reads through the resolved organisation and platform reads through platform permissions. A PostgreSQL trigger rejects ordinary row updates and deletes.
- Alternatives: Mutable current-state-only data; generic event sourcing; an external audit service for every request.
- Advantages: Clear attribution and transaction consistency with no event-sourcing infrastructure; the database trigger protects against accidental mutation in application code.
- Disadvantages: A database owner can still disable the trigger or alter the function; this is not tamper-proof, WORM storage or a retention policy. Retention and data-subject requirements need legal review.
- Consequences: Phase 02 mutation paths write sanitized audit rows and expose paginated authorized reads. Database integration tests cover the guard and transactional behavior.
- Conditions for revisiting: Compliance or legal retention requirements call for external immutable storage, privileged separation of duties or a defined retention/deletion schedule.
