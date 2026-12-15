# ADR-0022: Phase 04 inventory, routing, capacity and quotation contracts

- **Status:** Accepted
- **Date:** 2026-12-15
- **Context:** Phase 04 needs stable interfaces across a global illustrative catalogue, tenant vehicle operations, configurable pricing, guest customers and external routing providers.
- **Decision:** Store catalogue estimates separately from immutable request item snapshots, keep measurements in millimetres/grams with provenance, treat capacity as a conservative suitability assessment rather than a packing guarantee, normalize routing providers to integer metres/seconds, and calculate tenant rates using deterministic integer minor units. Published commercial versions and issued quotation snapshots are immutable. Guest access uses request-specific hashed credentials and verified contact. Acceptance produces an agreement record and outbox event only.
- **Alternatives:** Mutable quote prices, provider-authored client totals, opaque third-party route payloads, or treating a capacity estimate as vehicle allocation.
- **Consequences:** Historical quotes remain reproducible as catalogue, rates and routes change. Operators must resolve uncertainty before a fixed offer can be issued. Booking, allocation and payment remain later-phase responsibilities.
- **Revisit when:** A later approved phase establishes booking or payment contracts, or verified fleet measurements support stronger capacity claims.
