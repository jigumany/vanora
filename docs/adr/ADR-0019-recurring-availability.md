# ADR-0019: Recurring schedules and UTC exceptions

- Status: Accepted; implementation and DST verification evidence is tracked in the acceptance ledger.
- Context: UK weekly working hours are local wall-clock rules; leave and maintenance are absolute instants. DST transitions make fixed offsets unsafe.
- Decision: Store weekly weekday/local-time/timezone intervals and explicit overnight state; store exceptions as UTC instants. Evaluate half-open windows with lifecycle/compliance and negative exceptions ahead of positive exceptions and recurring hours.
- Alternatives: Persist all future weekly occurrences as UTC, fixed UTC offsets, a booking calendar in Phase 03.
- Advantages: Schedules follow local UK time while exceptions remain unambiguous instants.
- Disadvantages: Overnight and DST evaluation requires careful boundary tests; availability does not imply reserved capacity.
- Consequences: Phase 05 adds reservation checks without redefining working hours.
- Revisit for multi-region scheduling or complex labour agreements.
