# ADR-0024: Separate booking operational state machines

- Status: Accepted
- Context: Booking commitment, resource assignment, transport execution and payment can progress independently.
- Decision: Store booking, allocation, fulfilment and payment states separately, and record append-only histories/events for transitions.
- Alternatives: A single combined status field.
- Benefits: Independent state transitions and clearer recovery.
- Trade-offs: Read models combine dimensions.
- Consequences: Explicit actions validate each transition; generic status updates are not exposed.
- Revisit when: A formal workflow engine is adopted.
