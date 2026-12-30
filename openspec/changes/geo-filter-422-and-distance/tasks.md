# Tasks

- [x] 1. Answer a geo filter parse error from the object listing as a 422 response (`ObjectsController::geoFilterRefusal()`), with a unit test over the real parser
- [x] 2. Compute `_geo_distance` for a near filter and sort by it when no `_order` is given
- [x] 3. Unit tests for both, linked to the two REQ-GEO-004 scenarios with `@spec`
