# A malformed geo bounding box is a 422, and radius results carry their distance

## Why

The object listing post-filters on `geo.bbox` and `geo.near` + `geo.radius`. Two parts of REQ-GEO-004 are not met:

- A malformed bounding box (not four numbers, or west east of east) is answered with status 200 and `{error, results: [], total: 0}`. A client cannot tell that from an area with no records.
- A radius filter returns the matching objects in their listing order, without `_geo_distance`, so a client cannot show the nearest first.

## What changes

- A geo filter the parser refuses is answered HTTP 422 with the parser's reason, on both listing paths (the object-service listing and the magic-mapped listing).
- A `geo.near` filter adds `_geo_distance` (metres) to each returned object and orders the results nearest first, unless the request names its own `_order`.

## Impact

`ObjectsController` only. No schema or route change. Story: #17856.
