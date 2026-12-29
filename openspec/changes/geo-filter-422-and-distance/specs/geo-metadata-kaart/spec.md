## MODIFIED Requirements

### Requirement: REQ-GEO-004 -- Spatial queries in the API
API endpoints MUST support filtering objects by geographic criteria. Spatial query parameters MUST be available on the standard object list endpoints (`GET /api/objects/{register}/{schema}`) and via a dedicated search endpoint (`POST /api/objects/{register}/{schema}/geo-search`). The `MagicSearchHandler` MUST be extended to parse and execute spatial filters.

#### Scenario: REQ-GEO-004 filter objects within a bounding box
- **GIVEN** 200 `meldingen` objects across a city
- **WHEN** the API receives `GET /api/objects/{register}/{schema}?geo.bbox=5.10,52.05,5.15,52.10`
- **THEN** only objects with geo properties whose coordinates fall within the bounding box (west,south,east,north) MUST be returned
- **AND** the bounding box parameter MUST accept exactly 4 comma-separated decimal values
- **AND** invalid bounding boxes (e.g., west > east) MUST return a 422 error
- @e2e exclude an API filter with no screen of its own; asserted by phpunit:Controller\ObjectsControllerGeoRefusalTest::testAMalformedBoundingBoxIsA422 and Search\Service\Geo\GeoFilterApplierTest

#### Scenario: REQ-GEO-004 filter objects within radius of a point
- **GIVEN** 200 `meldingen` objects across a city
- **WHEN** the API receives `GET /api/objects/{register}/{schema}?geo.near=5.12,52.09&geo.radius=500`
- **THEN** only objects within 500 meters of the specified point MUST be returned
- **AND** results MUST be sorted by distance from the center point (ascending) unless another sort is specified
- **AND** each result MUST include a `_geo_distance` metadata field showing the distance in meters
- @e2e exclude an API filter with no screen of its own; asserted by phpunit:Controller\ObjectsControllerGeoNearestTest::testANearFilterListsTheNearestFirstWithItsDistance and ::testACallerSortKeepsTheListingOrder

#### Scenario: Filter objects within a polygon (geometry.within)
- **GIVEN** a set of objects with point coordinates
- **WHEN** the API receives `POST /api/objects/{register}/{schema}/geo-search` with body:
  ```json
  {
    "geometry": {
      "within": {
        "type": "Polygon",
        "coordinates": [[[4.8, 52.3], [5.0, 52.3], [5.0, 52.4], [4.8, 52.4], [4.8, 52.3]]]
      }
    }
  }
  ```
- **THEN** only objects whose geo property point lies within the specified polygon MUST be returned
- **AND** this MUST be compatible with the VNG Objects API `geometry.within` search pattern
- @e2e exclude a search-body behaviour with no screen of its own; asserted by phpunit:Search\Service\Geo\GeoSearchBodyScenarioTest::testTheVngWithinBodyKeepsOnlyPointsInsideThePolygon

#### Scenario: Filter objects that intersect a geometry
- **GIVEN** schema `wijken` with polygon boundaries and a query polygon that partially overlaps several wijken
- **WHEN** the API receives a geo-search with `"geometry": {"intersects": { ... polygon ... }}`
- **THEN** all wijken whose boundaries intersect (overlap, touch, or are within) the query polygon MUST be returned
- **AND** wijken completely outside the query polygon MUST NOT be returned
- @e2e exclude {a geo-search API filter with no screen of its own; asserted by phpunit:Search\Service\Geo\GeoSearchBodyScenarioTest::testIntersectsKeepsOverlappingAndContainedWijkenOnly (overlapping and contained wijken kept, the far-away one dropped) and ::testAWijkContainingTheQueryPolygonIntersects}

#### Scenario: Combine spatial and property filters
- **GIVEN** 200 `meldingen` objects with `locatie` and `status` properties
- **WHEN** the API receives `GET /api/objects/{register}/{schema}?geo.near=5.12,52.09&geo.radius=1000&status=open`
- **THEN** only objects within 1000 meters AND with `status=open` MUST be returned
- **AND** spatial filters MUST compose with all existing filter types (facet, search, date range)
