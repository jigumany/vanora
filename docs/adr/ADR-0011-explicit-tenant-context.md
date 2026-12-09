# ADR-0011: Explicit tenant context

- Status: Accepted for the MVP
- Context: HTTP requests and long-lived queue workers can process multiple organisations sequentially.
- Decision: Resolve the public organisation key from a trusted route, verify user and active membership, and attach an immutable context to the request for the middleware lifetime. Queries remain explicitly scoped. Clear request context in `finally`.
- Alternatives: Client-selected tenant ID; mutable application singleton; global Eloquent scope only.
- Consequences: Context is auditable and does not rely on an unguessable ID. HTTP middleware clears it in `finally`; the invitation outbox consumer establishes it from the persisted organisation and clears it on success and exception. Cross-tenant and sequential A/B worker-context tests exercise these paths.
- Revisit if a tested framework tenancy package becomes a clear fit.
