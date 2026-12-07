# ADR-0002: PostgreSQL and PostGIS

- **Status:** Accepted
- **Context:** Logistics requires reliable relational data and geographic coverage/routing primitives.
- **Decision:** PostgreSQL 17 with PostGIS 3.5.
- **Alternatives:** MySQL; separate geospatial store.
- **Advantages:** Mature transactions, constraints and spatial indexing in one datastore.
- **Disadvantages:** Spatial operations require specialist SQL knowledge and extension operations.
- **Consequences:** Integration CI must run PostGIS; keep spatial use explicit.
- **Revisit when:** Workload or operational requirements cannot be met by PostgreSQL extensions.
