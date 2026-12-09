# ADR-0013: Transactional outbox

- Status: Accepted for the MVP
- Context: Important asynchronous messages must not be lost between committing business state and publishing a queue job.
- Decision: Write versioned PostgreSQL outbox rows in the same transaction as business changes. A scheduled relay claims rows with `FOR UPDATE SKIP LOCKED` and an expiring lease, then dispatches Horizon jobs after commit. Consumers recheck current invitation state, use at-least-once semantics, retain safe error classes and back off; an operator command retries terminal failures.
- Alternatives: Direct post-commit dispatch only; distributed broker; event sourcing.
- Advantages: Avoids adding a broker and keeps business writes atomic with event intent; claims are safe across concurrent relays.
- Disadvantages: Email delivery can repeat if a worker crashes after SMTP acceptance but before marking the event complete. Exactly-once external delivery is not promised. Invitation token material is encrypted in the short-lived outbox payload and removed after processing; ordinary invitation records hold only a hash.
- Consequences: Organisation creation and invitation workflows use the outbox; scheduler, Horizon, retry, duplicate and concurrent-claim behavior have automated coverage. At-least-once mail semantics remain explicit.
- Conditions for revisiting: Throughput, replay, ordering or external-delivery guarantees exceed what a PostgreSQL outbox and Horizon can provide.
