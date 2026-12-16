# ADR-0027: Immutable booking amendments and manual financial records

- Status: Accepted
- Context: Post-acceptance scope and external payment events need an auditable history without silently changing the agreement.
- Decision: Use customer-accepted immutable change orders for commercial changes and an immutable integer-minor-unit ledger for manual payment/refund/correction records.
- Alternatives: Direct booking total edits, mutable payment rows or online payment integration.
- Benefits: Clear consent, idempotent records and bounded corrections/refunds.
- Trade-offs: Providers operate external payment and cancellation policies manually.
- Consequences: Balances are derived; no automatic penalty or funds movement is claimed.
- Revisit when: Approved commercial policies and a payment-processing phase exist.
