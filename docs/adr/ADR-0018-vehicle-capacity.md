# ADR-0018: Exact vehicle capacity

- Status: Accepted; Phase 03 verification evidence is tracked in the acceptance ledger.
- Context: Catalogue category dimensions are estimates and cannot prove a specific vehicle's load capacity.
- Decision: Store measured cargo and door dimensions as integer millimetres, usable payload and gross weight as integer grams, with an explicit verification flag. Preserve vehicle type defaults as labelled estimates.
- Alternatives: Floating-point metres/kilograms, trusting catalogue defaults, free-form capacity text.
- Advantages: Exact comparisons and database positivity/weight constraints avoid rounding errors and false verified claims.
- Disadvantages: Operators must measure and maintain each vehicle's actual capacity.
- Consequences: Future inventory-fit and pricing modules consume verified vehicle values only; no fitting algorithm is implemented in Phase 03.
- Revisit if certified vehicle data supports a trustworthy automated import.
