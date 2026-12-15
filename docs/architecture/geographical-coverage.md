# Geographical coverage

`service_areas` supports a radius around an active depot, explicit normalized full/outward postcode patterns, and valid WGS84 polygons. A composite foreign key keeps radius areas linked to a depot in the same organisation. A GiST index supports polygon spatial operations; depot points also have a GiST index. Longitude precedes latitude in input, PostGIS points and output.

`CoverageCheck` evaluates collection and delivery separately. Radius checks use `ST_DWithin` on geography values, so distance is in metres. Polygon checks use boundary-inclusive `ST_Covers`. Postcode coverage matches only a configured full postcode or outward code; it is not treated as a geographic polygon. Disabled areas are ignored. The result contains independent collection and delivery flags and structured rejection reasons. The check uses an enabled organisation service; it neither calculates a route nor selects a driver.
