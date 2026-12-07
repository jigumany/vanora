# ADR-0008: Single Next.js application for the MVP

- **Status:** Accepted
- **Context:** Future public marketplace, provider sites, company portal and admin need a cohesive product.
- **Decision:** One App Router application with route and component boundaries.
- **Alternatives:** Separate apps per portal; server-rendered Laravel frontend.
- **Advantages:** Shared design, deployment and session model.
- **Disadvantages:** Requires careful access control and route boundaries as roles expand.
- **Consequences:** Do not scaffold native clients or separate portals in Phase 01.
- **Revisit when:** Independent product ownership or scaling justifies separation.
