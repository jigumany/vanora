# Phase 04 rate-card versioning

Rate cards are owned by one provider organisation and may be scoped to an enabled provider service, vehicle type, both or neither. Published applicability is resolved at the request's preferred date and selected vehicle. The most specific matching version wins (service plus vehicle, then one dimension, then global); multiple equally specific matches are an explicit configuration error. A published interval cannot overlap another published interval with identical applicability.

Commercial fields live in a version row. Editing a card with a draft updates that draft. After publication, a change creates a new draft version. Database triggers protect published and retired commercial values. Publication locks the provider and card rows, checks overlap in the transaction, writes an audit event and makes the version immutable. Retirement changes only lifecycle state and does not rewrite an issued quotation snapshot. Currency is explicit ISO uppercase; MVP entry uses the provider's configured currency.

Previews run the stored server-side version through the deterministic calculator. Only members with pricing view/manage/publish permissions can read, edit, preview, publish or retire the corresponding records. Rate configuration is never returned to customer quotation resources.
When more than one published card applies, selection prefers a service-and-vehicle card, then a service-specific card, then a vehicle-specific card, then a generic card. Multiple versions at the winning specificity are rejected as a configuration error.
