# Geo-fences on a schema fire an event when an object is created inside one

## Why

A schema that holds locations has no way to react to where a new object lands. An app builder who wants a workflow or webhook to run when a report is filed in a district has to write app code today. REQ-GEO-010 asks for geo-fences declared on the schema and an event per matching geo-fence.

## What changes

- A schema's configuration can carry `geoFences`: a list of named GeoJSON polygons, each with the geo property it watches and the event types it fires (`create`, `enter`, `exit`).
- Saving a schema refuses a geo-fence whose polygon ring is not closed, or whose area is 100 m² or less, with a message that names the geo-fence.
- When an object is created with its watched property inside a geo-fence that lists `create`, OpenRegister fires one `ObjectCreatedInGeoFence` event per matching geo-fence. The event carries the object data, the geo-fence name and its boundary id. Webhooks and n8n can subscribe to it.
- The point-in-polygon test reuses `GeoSpatialEvaluator` in `lib/Search/Service/Geo/`.

Entering and leaving a geo-fence on update (`enter`, `exit`) is the next story. This change stores those event types but does not fire them yet.

## Impact

- `lib/Search/Service/Geo/`: the geo-fence declaration, its validation and the matcher.
- The schema save path: validation of `geoFences`.
- The object-created path: a listener that fires `ObjectCreatedInGeoFence`.
- Tracking story: ConductionNL/openregister#17334.
