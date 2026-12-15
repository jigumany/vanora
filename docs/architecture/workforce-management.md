# Workforce management

An operational workforce profile belongs to an organisation membership, not directly to a global user. A company owner may also have driving or loading capability. Authentication role, membership status, workforce status and driving verification are distinct. A composite foreign key prevents linking a profile to another organisation's membership or depot.

Driver-to-vehicle authorisations connect same-organisation profiles and vehicles, with effective and expiry dates and revocation state. Authorisation permits future assignment consideration; it is neither a vehicle allocation nor a reservation. Tenant-scoped workforce endpoints update capabilities, depot and default vehicle; the authorisation endpoint replaces the driver's authorised vehicle set transactionally. Eligibility checks current membership, profile lifecycle, driving capability, verification and effective authorisation dates.
