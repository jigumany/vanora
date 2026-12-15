# Fleet management

Vehicles belong to one organisation, refer to a global vehicle type and may refer to a same-organisation active depot. Registrations are normalized to uppercase without spaces. A partial unique index prevents duplicate non-retired registrations within one organisation. Vehicle status is draft, active, inactive, maintenance or retired. Retirement is terminal. Capacity verification is separate from operational status.

Dimensions use integer millimetres and weights integer grams. Positive-value and payload-versus-gross-weight constraints protect stored values. Vehicle type defaults cannot be treated as measured vehicle capacity. The equipment pivot stores positive quantities against configurable global equipment types. Historical vehicle and depot references are retained rather than deleted.

The vehicle API supports registration, tenant-scoped listing and updates, lifecycle transitions, maintenance intervals, and complete replacement of equipment quantities. Activation requires measured dimensions and usable payload with an explicit capacity verification. The frontend displays dimensions in millimetres and accepts user payload in kilograms, converting to integer grams at the API boundary.
