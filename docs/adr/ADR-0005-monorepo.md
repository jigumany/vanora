# ADR-0005: Monorepo application structure

- **Status:** Accepted
- **Context:** MVP has one API and one web application maintained together.
- **Decision:** Keep API, web, infrastructure and documentation in one repository.
- **Alternatives:** Separate repositories; polyrepo per domain.
- **Advantages:** Atomic changes, shared CI and simple developer onboarding.
- **Disadvantages:** CI needs path-aware efficiency as the repository grows.
- **Consequences:** Keep boundaries in directories and avoid unnecessary shared packages.
- **Revisit when:** Independent release/ownership cycles become materially beneficial.
