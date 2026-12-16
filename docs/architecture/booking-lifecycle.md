# Booking lifecycle

A booking is created only from a customer-accepted, issued quotation revision. `CreateBookingFromAcceptedQuotation` locks the quotation, request and acceptance; the acceptance uniqueness constraint makes the operation idempotent. A provider-scoped locked sequence generates `VN-B-*` references. The booking stores a frozen commercial snapshot and operational contact/stop snapshots. Changes to accepted price use immutable change orders; schedule and non-commercial operational amendments have separate histories.

Booking, allocation, fulfilment and payment state are independent. Customer access uses account ownership or the existing verified guest quotation credential. Provider access uses tenant membership and permission checks. Cancellation before custody releases active resources and creates refund obligations for received payments; no cancellation penalty is inferred automatically.
