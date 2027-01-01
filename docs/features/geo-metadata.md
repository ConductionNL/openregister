# Geo Metadata & Map Visualization

## Overview

OpenRegister will support storing, validating, querying, and visualizing geospatial data via GeoJSON integration, PDOK (Publieke Dienstverlening Op de Kaart) address lookup, and map visualization in the admin interface. This enables location-aware registers for permits, environmental data, social services, and other spatial datasets common in Dutch government use cases.

**Status**: Planned (spec defined, implementation pending)

## Planned Capabilities

### GeoJSON Property Type

A new JSON Schema property type `format: geojson` will be added to support geospatial data:

```json
{
  "properties": {
    "locatie": {
      "type": "object",
      "format": "geojson",
      "title": "Locatie",
      "description": "Geografische locatie van de melding"
    }
  }
}
```

Supported GeoJSON geometry types: `Point`, `LineString`, `Polygon`, `MultiPoint`, `MultiLineString`, `MultiPolygon`, `GeometryCollection`.

### Coordinate Reference Systems

| System | Description | Use case |
|--------|-------------|---------|
| WGS84 (EPSG:4326) | GPS coordinates (lat/lon) | Default; international |
| RD New (EPSG:28992) | Dutch National Grid | Dutch government data (BAG, BGT, BRO) |

Conversion between WGS84 and RD is performed server-side via `proj4php`.

### PDOK Integration

When a schema property is configured with `format: geojson, pdokLookup: true`, the UI provides:

- Address autocomplete via the PDOK Locatieserver API
- Point placement on a map (Leaflet)
- Reverse geocoding (click on map → fill address fields)

PDOK data sources supported:

| Source | Description |
|--------|-------------|
| BAG (Basisregistratie Adressen en Gebouwen) | Addresses and buildings |
| BGT (Basisregistratie Grootschalige Topografie) | Large-scale topography |
| BRO (Basisregistratie Ondergrond) | Subsurface data |
| Kadaster (BRK) | Land registry parcels |

### Spatial Querying

Objects with geospatial fields can be queried by location:

```
GET /api/objects/{register}/{schema}?locatie[within]={"type":"Polygon","coordinates":[...]}
GET /api/objects/{register}/{schema}?locatie[near]={"lat":52.370216,"lon":4.895168,"radius":500}
GET /api/objects/{register}/{schema}?locatie[bbox]=4.8,52.3,5.0,52.5
```

Spatial queries are executed via PostGIS (PostgreSQL) or equivalent Solr/Elasticsearch spatial plugins.

### Map Visualization

The admin UI includes a map view for schemas with geospatial properties:

- Leaflet-based map with PDOK background tiles
- Object locations shown as markers, lines, or polygons
- Cluster markers for large datasets
- Click on a marker to open the object detail panel
- Filter objects by drawing a bounding box on the map

### Faceting on Location

Geospatial properties with `facetable: true` produce geographic facets:

- Grid-based heat map showing object density
- Municipality/province boundary aggregation (via PDOK administrative boundaries)
- Distance-from-point facets (0-1km, 1-5km, 5-25km, >25km)

## Schema Configuration Example

```json
{
  "title": "Meldingen openbare ruimte",
  "properties": {
    "titel": { "type": "string" },
    "categorie": { "type": "string", "enum": ["wegdek", "groen", "verlichting"] },
    "locatie": {
      "type": "object",
      "format": "geojson",
      "pdokLookup": true,
      "coordinateSystem": "WGS84",
      "facetable": {
        "type": "geo_grid",
        "title": "Locatie"
      }
    },
    "adres": {
      "type": "object",
      "properties": {
        "straat": { "type": "string" },
        "huisnummer": { "type": "string" },
        "postcode": { "type": "string", "pattern": "^[0-9]{4}[A-Z]{2}$" },
        "stad": { "type": "string" }
      }
    }
  }
}
```

## Geo-fences

A schema can declare geo-fences: named areas over one of its geo properties. When an object is created with that property inside a geo-fence, OpenRegister fires an `ObjectCreatedInGeoFenceEvent` for that geo-fence. When an update moves an object into or out of one, it fires an `ObjectEnteredGeoFenceEvent` or an `ObjectExitedGeoFenceEvent`. An object in two overlapping geo-fences fires two events, one for each.

Declare them under `geoFences` in the schema's configuration:

```json
{
  "configuration": {
    "geoFences": [
      {
        "name": "district-north",
        "property": "location",
        "boundaryId": "district-north-2026",
        "polygon": {
          "type": "Polygon",
          "coordinates": [[[4.88, 52.38], [4.92, 52.38], [4.92, 52.40], [4.88, 52.40], [4.88, 52.38]]]
        },
        "events": ["create", "enter", "exit"]
      }
    ]
  }
}
```

- `name` is required and unique on the schema.
- `property` names the geo property the geo-fence watches. Its value must be GeoJSON.
- `polygon` is a GeoJSON Polygon in WGS84 (longitude, latitude). Every ring must be closed, and the area must be larger than 100 m². Holes are subtracted. The area is measured on a flat plane around the polygon's mean latitude, which is accurate for areas the size of a city but not for a polygon that crosses the 180° meridian or lies near a pole.
- `events` lists `create`, `enter` and `exit`. `create` fires when an object is created inside the geo-fence. `enter` fires when an update moves an object's location into it, and `exit` when an update moves it out. An update that keeps the location inside, or outside, fires nothing.
- `boundaryId` is optional and defaults to the name.

Saving a schema with an invalid geo-fence is refused, and the message names the geo-fence. For example: `geoFences: Geo-fence "district-north" has a ring that is not closed.`

Webhooks can subscribe to the events "Object Created In Geo-fence", "Object Entered Geo-fence" and "Object Exited Geo-fence". The payload carries the object, its register and schema, and `geoFence` with the `name` and `boundaryId`. Entering and leaving also carry `occurredAt`, the time of the update. n8n workflows receive it through such a webhook.

## Standards

| Standard | Role |
|----------|------|
| GeoJSON (RFC 7946) | Geospatial data format |
| WGS84 (EPSG:4326) | GPS coordinate reference system |
| RD New (EPSG:28992) | Dutch National Grid |
| PDOK Locatieserver API | Dutch government address/location lookup |
| PostGIS | Spatial query execution on PostgreSQL |

## Related Features

- [Registers & Schemas](registers-and-schemas.md) — geospatial properties configured on schemas
- [Search, Filtering & Faceting](search-and-faceting.md) — spatial queries and geographic facets
- [Object Storage & Lifecycle](object-storage.md) — GeoJSON stored as object properties
