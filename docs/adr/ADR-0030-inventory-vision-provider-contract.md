# ADR-0030: Inventory vision provider contract

Status: Accepted for Phase 06

## Decision

Isolate vision calls behind a provider contract and typed request/result DTOs. Start with a configurable OpenAI Responses API adapter and deterministic fake. Send only re-encoded derivatives, request strict versioned JSON Schema, disable provider response storage, and independently validate all output. Persist a bounded provider reference and usage counts, never raw responses or credentials. Provider/model/prompt/schema versions are attached to each analysis.

## Consequences

Changing provider does not change inventory or quotation behavior. Provider availability, regional transfer, contractual processing terms, and data-retention review remain deployment prerequisites. No default model is hardcoded; configuration must select one.
