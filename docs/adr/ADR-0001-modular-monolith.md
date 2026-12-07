# ADR-0001: Modular monolith instead of microservices

- **Status:** Accepted
- **Context:** MVP capabilities share a small team and evolving domain.
- **Decision:** One Laravel application with domain-oriented modules introduced as needed.
- **Alternatives:** Microservices; a flat unstructured application.
- **Advantages:** Simple deployment, transactions and local development; clear future boundaries.
- **Disadvantages:** Requires discipline to preserve boundaries; scaling is application-wide initially.
- **Consequences:** Avoid speculative abstractions and cross-domain coupling.
- **Revisit when:** Independent scaling or ownership needs outweigh deployment and consistency costs.
