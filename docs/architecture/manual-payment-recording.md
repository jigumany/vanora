# Manual payment recording

Phase 05 records external payments only; it does not process cards or move funds. Financial entries use integer minor units and the booking currency. Idempotency keys are unique per provider. Confirmed payment, correction and completed refund entries are immutable. Refund obligations remain pending until externally paid and recorded. Corrections/refunds cannot exceed the originating payment. Outstanding balance and customer credit are derived from the immutable ledger and current accepted booking total.

Payment status is recomputed after payment entries, accepted commercial changes and cancellation. Cancellation with an unpaid refund obligation is refund_pending; when the full recorded refund is paid it becomes refunded.
