# ADR-0007: Deterministic pricing with AI-assisted inventory

- **Status:** Accepted
- **Context:** Customers need explainable quotations while image analysis can help estimate loads.
- **Decision:** Deterministic rate-card rules calculate prices; AI may suggest inventory dimensions, weight and vehicle needs for review.
- **Alternatives:** AI-generated prices; manual-only inventory and pricing.
- **Advantages:** Reproducible, auditable prices while reducing inventory entry effort.
- **Disadvantages:** Rate cards need maintenance; AI estimates need uncertainty and review handling.
- **Consequences:** AI outputs never directly become authoritative prices.
- **Revisit when:** Evidence supports safe automation with clear controls and auditability.
