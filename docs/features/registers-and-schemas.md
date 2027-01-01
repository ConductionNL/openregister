# Registers & Schemas

## Overview

Registers and Schemas form the foundational data model in OpenRegister. A **Register** is a named container that groups one or more related schemas and their objects — analogous to a database or application namespace. A **Schema** is a JSON Schema-based definition that specifies the structure, validation rules, types, and authorization policies for objects stored within a register.

Together they provide a schema-driven, storage-independent architecture: all objects are validated against their schema before persistence, and schema definitions can be sourced from standards (Schema.org, GGM) or defined manually.

## Key Concepts

### Registers

A register is a logical grouping of schemas and objects. It provides:

- A shared namespace for a domain (e.g., `meldingen-register`, `personen-register`)
- Default authorization that cascades to schemas without their own RBAC
- Configuration export/import in OpenAPI 3.0.0 format for environment portability
- Slug-based routing so every register gets its own REST and GraphQL API surface
- Optional multi-tenancy scoping via the `organisation` field

### Schemas

A schema defines the structure and validation rules for objects. Key capabilities:

- **JSON Schema validation** — properties, required fields, types (`string`, `integer`, `number`, `boolean`, `array`, `object`), formats (`date`, `date-time`, `uuid`, `email`, `uri`)
- **Schema versioning** — semantic versioning (`MAJOR.MINOR.PATCH`) with automatic increment on structural changes
- **Translatable properties** — `translatable: true` on a property enables multi-language object values
- **Computed properties** — `computed: true` with a Twig expression evaluates derived values at save or read time
- **Facetable properties** — `facetable: true` or a configuration object enables faceted drill-down search
- **Authorization block** — per-property and per-schema RBAC rules (see [Access Control](../Features/access-control.md))
- **Hooks** — lifecycle callbacks to workflow engines (see [Workflow Automation](workflow-automation.md))
- **Archive configuration** — `archive.enabled`, `archive.defaultNominatie`, `archive.defaultBewaartermijn` for automatic archival metadata (see [Archiving](archiving.md))

### Field types of their own

Besides the JSON Schema types, a property can declare a type OpenRegister checks itself. Each one is offered in the schema editor's type list.

| Type | Value | Refused when |
|------|-------|--------------|
| `color` | A colour, written as hex (default), `rgba` or `oklch` per the property's `format` | It does not match that notation |
| `recurrence` | An RFC 5545 repeat rule, such as `FREQ=WEEKLY;BYDAY=TU` | The rule does not parse |
| `calendar-range` | `{ "start": ..., "end": ... }`, a period kept as one value. `format: date` makes both `YYYY-MM-DD`; the default `date-time` takes a time too | `start` or `end` is missing, either breaks the format, or `end` is before `start` |
| `image-url` | A URL, or `{ "url", "width", "height", "altText", "format" }`. A bare URL is stored as `{ "url": ... }`, so a read always returns the object | `url` is not a URL, `width`/`height` is not a positive whole number, or `format` is not one of `jpeg`, `png`, `webp`, `avif`, `svg` |

A refused value fails the save with HTTP 422 and a message that names the property, for example `Property 'period': calendar-range 'end' (2026-05-01T09:00:00Z) must be >= 'start' (2026-05-01T17:00:00Z)`. Nothing is stored.

```json
{
  "period": { "type": "calendar-range", "format": "date" },
  "cover": { "type": "image-url" }
}
```

In the generated OpenAPI document, every `calendar-range` property refers to one `CalendarRange` component and every `image-url` property to one `ImageUrl` component.

The members of a `calendar-range` take the usual range operators, so `GET /api/objects/{register}/booking?period.start.gte=2026-05-01&period.end.lte=2026-05-31` finds the bookings that lie within May. The members are compared as text, which orders ISO dates and UTC date-times correctly; a bare date bound such as `2026-05-31` sorts before any time on that day, so use `period.end.lt=2026-06-01` to include the whole last day.

A `calendar-range` cannot be converted from another type on a schema that already holds objects: migrate the records first.

### Schema Sources

Schemas can be imported from:

| Source | Description |
|--------|-------------|
| Manual | Define properties and validation rules in the UI or API |
| Schema.org | Import standardized vocabulary (Person, Organization, Event, etc.) |
| GGM (Gemeentelijk Gegevensmodel) | Dutch municipal data model for government registers |
| Custom JSON Schema | Upload or POST any valid JSON Schema document |
| OAS Import | Import schema definitions from an existing OpenAPI 3.0+ specification |

## Reading a register's model as a diagram

The register page shows its schemas as cards by default. Choose **Diagram**
above the cards to see the register's model instead: every schema is a box with
its properties, and every link between two schemas is a line labelled with the
property that makes it, `1` or `n` for one or many, and the inverse property
when one is declared (`documenten (n) ↔ zaak`).

The diagram is read from the schema definitions every time it opens, so it is
never out of date. A link comes from a property's `$ref` (or `items.$ref` for a
list) and from the schema's declared relations (`x-openregister-relations`).

- **A box with a dashed border** is a schema in another register. When you may
  not open that register it shows as *A schema you cannot open*, without its
  name or properties.
- **A broken link** (a reference to a schema that no longer exists) is drawn as
  a dashed red box named after the reference, so it can be found and fixed
  instead of silently disappearing.
- **Click a box** (or focus it and press Enter) to open that schema. **Click a
  line** to open the schema that holds the property.
- **Drag a box** to move it. Where you put the boxes is remembered for you, per
  register; other people keep their own layout.
- **Download as SVG** saves the diagram as it is laid out, for documentation.
- Below the diagram, **Links between schemas** lists the same links as a table,
  for keyboard and screen-reader use.

Above 50 schemas the boxes show their titles only, so a large register stays
readable.

## API

### Registers

```
GET    /api/registers                  List all registers (with pagination)
POST   /api/registers                  Create a new register
GET    /api/registers/{id}             Get a register by ID or slug
PUT    /api/registers/{id}             Update a register
DELETE /api/registers/{id}             Delete a register
GET    /api/registers/{id}/export      Export register configuration as OpenAPI YAML
GET    /api/registers/{id}/model       The register's schemas as nodes and their links as edges
POST   /api/registers/import           Import register + schemas from OpenAPI YAML
```

### Schemas

```
GET    /api/schemas                    List all schemas
POST   /api/schemas                    Create a new schema
GET    /api/schemas/{id}               Get a schema by ID or slug
PUT    /api/schemas/{id}               Update a schema
DELETE /api/schemas/{id}               Delete a schema
POST   /api/schemas/import             Import schema from JSON Schema or Schema.org URL
GET    /api/schemas/{id}/oas           Get the OpenAPI spec generated from this schema
```

## Configuration Export / Import

Register configurations (including all schemas, hooks, and authorization blocks) can be exported and imported as OpenAPI 3.0.0 documents. This enables:

- Environment promotion (dev → test → production)
- Version-controlled schema definitions in Git
- Sharing register templates between organisations
- Idempotent re-import: running an import twice produces the same result

The export format uses slug-based references so imported configurations work regardless of database IDs on the target environment.

## Standards

| Standard | Role |
|----------|------|
| JSON Schema (Draft 7 / 2020-12) | Property type/format validation |
| Schema.org | Vocabulary import |
| GGM (Gemeentelijk Gegevensmodel) | Dutch municipal schema import |
| OpenAPI 3.0.0 | Configuration export/import format |
| NL API Design Rules | REST endpoint naming and versioning conventions |

## Related Features

- [Object Storage & Lifecycle](object-storage.md) — objects stored under schemas
- [Access Control (RBAC)](../Features/access-control.md) — schema-level and property-level authorization
- [OpenAPI & GraphQL APIs](api-generation.md) — auto-generated API from schema definitions
- [Computed Fields](computed-fields.md) — Twig-evaluated derived properties on schemas
- [Workflow Automation](workflow-automation.md) — schema hooks on lifecycle events
