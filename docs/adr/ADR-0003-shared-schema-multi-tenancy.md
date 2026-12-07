# ADR-0003: Shared-schema multi-tenancy

- **Status:** Accepted
- **Context:** MVP serves multiple providers and independent drivers with limited operational overhead.
- **Decision:** Shared PostgreSQL database and schema; organisation-owned rows carry explicit organisation ownership. Users may join multiple organisations; independent drivers are single-member organisations. Customers and marketplace requests may be unowned.
- **Alternatives:** Database per tenant; schema per tenant.
- **Advantages:** Economical operations, straightforward cross-marketplace workflows and migrations.
- **Disadvantages:** Isolation is application-critical; a query bug can cross tenant boundaries.
- **Consequences:** Enforce explicit context, policies, scoped queries and database constraints. A global Eloquent scope alone is not sufficient. Test cross-tenant denial.
- **Revisit when:** Regulatory isolation, noisy-neighbor or residency requirements warrant separate stores.
