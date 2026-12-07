# ADR-0004: REST and OpenAPI

- **Status:** Accepted
- **Context:** Web and future mobile clients require a stable, inspectable contract.
- **Decision:** Versioned REST JSON API under `/api/v1`, documented using OpenAPI 3.1.
- **Alternatives:** GraphQL; unversioned bespoke endpoints.
- **Advantages:** Broad tooling, familiar HTTP semantics and clear client generation path.
- **Disadvantages:** Requires deliberate compatibility/versioning and may duplicate representations.
- **Consequences:** Standardize validation/error envelopes, status codes, correlation IDs, pagination and future idempotency.
- **Revisit when:** Client query requirements justify an additional query layer.
