# ADR-0031: Human-confirmed recognition suggestions

Status: Accepted for Phase 06

## Decision

Recognition produces editable suggestions, not operational inventory. A customer or authorized provider must review descriptions/counts, resolve duplicate image views, choose any catalogue match, provide actual measurements where known, and confirm. AI-derived dimensions and weights are never treated as measurements. Catalogue estimates preserve estimate provenance; missing custom-item measurements use `unknown` provenance. Confirmation is transactional, audited, outbox-backed, and idempotent.

## Consequences

Quoting uses the existing confirmed inventory and deterministic pricing/capacity rules. Low-confidence or unrecognized items can be handled manually. Recognition cannot create a quotation, booking, reservation, payment, or price.
