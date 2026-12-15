# ADR-0016: PostGIS coverage

- Status: Accepted; Phase 03 verification evidence is tracked in the acceptance ledger.
- Context: Collection and delivery eligibility differ, and distances in latitude/longitude degrees are not meaningful metres.
- Decision: Store WGS84 depot points and valid service-area polygons; use geography `ST_DWithin` for metre radius checks, boundary-inclusive `ST_Covers` for polygons, and exact normalized postcode/outward-code rows as a separate mechanism. Apply GiST indexes and tenant constraints.
- Alternatives: String prefix matching alone, external map API, geographic-degree distance, a full GIS management product.
- Advantages: PostgreSQL handles spatial filtering and explicit collection/delivery rules without a paid integration.
- Disadvantages: Postcodes are not precise boundaries; polygon entry needs validation and a usable editor.
- Consequences: Future pricing/dispatch consumes structured coverage results and must not reinterpret postcode rows as polygons.
- Revisit when national postcode boundary data or routing requirements justify a licensed geographic dataset.
