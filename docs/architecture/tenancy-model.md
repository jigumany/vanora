# Tenancy model

See [ADR-0003](../adr/ADR-0003-shared-schema-multi-tenancy.md). Use one shared PostgreSQL database/schema, explicit organisation ownership, and users who may belong to multiple organisations. Independent drivers are single-member organisations. Customers and marketplace requests can be independent. Future isolation combines explicit tenant context, policy authorization, scoped database operations and database constraints. Global ORM scopes are defense in depth only.
