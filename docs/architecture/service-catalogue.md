# Service catalogue

`transport_services`, `vehicle_types` and `equipment_types` are global configurable rows with stable codes and immutable public identifiers. The idempotent catalogue seeder adds missing defaults without overwriting administrator edits. Platform administration requires separate platform permissions and the production MFA lockout remains active. Vehicle type measurements are illustrative estimates; actual capacity belongs to each vehicle.

`organisation_services` binds a tenant to an offering and stores notice, advance period, minimum crew, labour, manual review and same-day settings. A pivot stores eligible vehicle types. New or re-enabled offerings require an active global service. Disabling a global service does not delete historical tenant configuration; `effective_enabled` reflects both flags. Tenant mutations and their audit rows share a transaction.
