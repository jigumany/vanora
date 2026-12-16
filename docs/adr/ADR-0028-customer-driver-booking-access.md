# ADR-0028: Customer and assigned-driver booking access

- Status: Accepted
- Context: Customers and transport workers need different subsets of a provider-owned booking.
- Decision: Customers access only their owned booking or a booking under the existing verified guest quotation credential. Drivers and assistants access only current allocations linked to their active organisation membership; only a verified assigned driver can record transport milestones. Financial and provider configuration fields are excluded from those read models.
- Alternatives: Public booking IDs, provider-wide employee access, or a new guest credential system.
- Benefits: Explicit ownership and least-privilege operational access.
- Trade-offs: Claiming a guest quote request revokes its guest credential and moves access to the customer account.
- Consequences: Every query scopes by ownership or current assignment and current membership state.
- Revisit when: Platform support workflows gain an explicit audited access grant.
