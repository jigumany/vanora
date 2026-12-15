# ADR-0015: Global catalogues and tenant service configuration

- Status: Accepted; Phase 03 verification evidence is tracked in the acceptance ledger.
- Context: Service offerings, equipment and vehicle categories evolve as commercial configuration, while every operator owns its own service settings and physical resources.
- Decision: Store transport services, vehicle types and equipment types as platform-owned configurable rows with immutable stable codes/public IDs and explicit active flags. Organisation services reference the global catalogue and carry their own notice, crew, description and handling options. Vehicle-type measurements are illustrative integer millimetres/grams; they never verify a particular vehicle's capacity. Extend existing relational permissions and Laravel policies.
- Alternatives: PHP enums for catalogue data; duplicated catalogues per tenant; generic metadata/EAV tables; independent permission package.
- Advantages: Stable historical references, configurable presentation and clear platform/tenant ownership without a second access-control system.
- Disadvantages: Disabling a global entry requires checking current catalogue state when future work is accepted. Catalogue defaults require operator verification and may be incomplete.
- Consequences: No destructive catalogue deletes or prices. Seed missing defaults idempotently without overwriting administrator changes. New or re-enabled tenant offerings require an active platform service; preserving an existing disabled historical configuration is allowed. Public API bodies never choose organisation ownership. All meaningful configuration writes audit in the same transaction; no outbox event is added without a real consumer.
- Revisit when: Regional catalogue ownership or externally versioned commercial standards need distinct authoritative sources.
