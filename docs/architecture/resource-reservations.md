# Resource reservations

`resource_reservations` is the authoritative operational capacity ledger. A group reserves vehicles and workforce atomically as held or confirmed; holds expire through the scheduled `vanora:expire-reservation-holds` command. PostgreSQL GiST exclusion constraints reject overlapping active intervals for a tenant resource and for the physical user behind a workforce profile, including across organisations. A trigger validates tenant ownership and derives physical workforce identity. Availability schedules are checked before insertion but PostgreSQL is the final concurrency guard.

Allocation and reassignment run inside a transaction. Existing reservations are released and a replacement group is confirmed in the same transaction, so failed eligibility or overlap checks preserve the prior allocation. Resource windows are UTC half-open intervals.
