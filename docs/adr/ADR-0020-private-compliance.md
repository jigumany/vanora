# ADR-0020: Private compliance documents and eligibility

- Status: Accepted; Phase 03 verification evidence is tracked in the acceptance ledger.
- Context: Vehicle and driver evidence is sensitive and may expire or be rejected independently of operational status.
- Decision: Store files on a private disk, expose metadata separately, separate tenant metadata/upload/review/download permissions, and add MFA guarded platform review. Keep review/supersession state and require valid unexpired documents for tenant-configured eligibility. Queue threshold reminders through the transactional outbox, deduplicated by document, expiry date and threshold.
- Alternatives: Public signed file URLs as the only access check, status-only compliance flags, document blobs in general API responses.
- Advantages: Review state is attributable and document access follows current tenant permissions.
- Disadvantages: Secure storage, retention and reminder processing add operational work.
- Consequences: Expired or missing required evidence blocks operational eligibility; a positive availability exception cannot bypass compliance. Production document uploads return 503 until a malware-scanning capability is integrated; local and test uploads remain enabled.
- Revisit when an external document-verification provider or legal retention policy is adopted.
