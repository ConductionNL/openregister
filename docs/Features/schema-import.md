---
title: Schema Import from Standards
sidebar_position: 31
description: Import register schemas live from schema providers (DON, GGM, schema.org and your own), with a reference plan, import provenance, guarded update from source and a nightly check.
keywords:
  - Open Register
  - Schema Import
  - Schema.org
  - GGM
  - Gemeentelijk Gegevensmodel
  - JSON-LD
---

# Schema import from external sources

OpenRegister builds a register schema from an external source instead of
you writing JSON Schema by hand. Sources are **schema providers**: OpenRegister
reads them live, over the network, when you browse, preview or import. A
schema keeps a record of where it came from, so you can check the source later
and pull in changes without losing local work.

Schema import only brings in **schemas**, never object data.

## Schema providers

A provider says where a source lives and how to read it. Three presets ship
with the app, declared in code so a release can correct their URLs:

| Preset id | Source | Kind |
|---|---|---|
| `don` | Developer Overheid (DON) schema register | `json-schema-tree` |
| `ggm` | Gemeentelijk Gegevensmodel v3.0.0 (Gemeente Delft) | `ggm-release` |
| `schemaorg` | Schema.org, current JSON-LD vocabulary | `rdf-vocabulary` |

For a preset only the enabled state and its credential are stored. An
administrator can add **custom providers** of these kinds: `json-schema-url`,
`json-schema-tree` (a GitHub folder), `openapi-document`, `objecttypen-api`
and `rdf-vocabulary`.

A provider can hold a **credential** (stored in a secret, never returned by
the API). It is sent only to the provider's own hosts, as a bearer token unless
the provider sets `secretHeader`. Reading is open to users; creating, changing
and deleting providers is for administrators.

```bash
GET    /api/schema-providers                   # list
POST   /api/schema-providers                   # add a custom provider
PUT    /api/schema-providers/{id}              # change, enable or disable
DELETE /api/schema-providers/{id}
POST   /api/schema-providers/{id}/probe        # is the source reachable?
GET    /api/schema-providers/{id}/browse?q=person
POST   /api/schema-providers/{id}/preview      # what would an import create?
POST   /api/schema-providers/{id}/import
```

Errors use one model with a code: `provider_not_found` (404),
`invalid_provider` (422), `reference_not_found` (422), `forbidden` (403),
`reference_plan_required` (409) and `slug_collision` (409).

```bash
# Import the Person type from the schema.org preset
POST /api/schema-providers/schemaorg/import
{ "reference": "Person", "targetRegister": 42 }
```

## The reference plan

A source schema often points at other schemas. Before it writes anything,
the import lists every such reference. You decide per reference whether to
import it too, link it to a schema you already have, or leave it out.
While a reference is undecided the import answers `409 reference_plan_required`
and nothing is written. Send your choices as `referencePlan` in the import
body.

## Limits and the drop report

The importer keeps what OpenRegister's schema validator accepts. A schema or
property it cannot keep is listed under `dropped` in the result. When nothing
landed the answer is 422, when only part landed it is 207. The result also
lists what was `created`, `updated` and `skipped`.

## Provenance and update from source

Every imported schema records in `configuration.importSource` where it came
from, the source version, the import time, the provider licence and the
**imported baseline** of its properties. Updating from the source uses a
three-way merge that never silently destroys local work:

- `POST /api/schemas/{id}/reimport` returns a **diff preview** (added,
  removed, changed, kept local, conflicts);
- pass `apply: true` to write it;
- properties you added locally, and properties you changed locally while the
  source did not, are kept;
- a property changed both locally and in the source is a **conflict**. It is
  not overwritten until you decide per property: `resolveConflicts: ["name"]`
  takes the source version, `keptConflicts: ["name"]` keeps your local one;
- the write goes through the normal schema update, so schema versioning and
  the breaking-change check apply as for any other change.

Applying an update always needs a person. Nothing is applied on its own.

## The nightly check

A background job checks every provider-linked schema against its source once a
night and records the result in the schema's `importSource.lastCheck`. It only
looks: it never applies an update. A disabled or deleted provider is skipped.
An administrator switches the job off with the app setting
`schema_import_nightly_check` set to `false`. The last run's counts are kept
in `schema_import_nightly_summary`.

## Bundled dialect endpoints

The earlier endpoints stay for the schema.org and GGM dialects:

### Schema.org import

Reference a type by IRI (`https://schema.org/Person`) or bare name
(`Person`). The importer:

- maps each Schema.org property to a JSON Schema property, carrying its
  description over;
- maps Schema.org datatypes to JSON Schema types/formats (see the table
  below);
- imports the type's **direct** properties by default; ancestor
  (inherited) properties are added only when `includeAncestors` is set;
- accepts an optional `propertySubset` (Schema.org types are large —
  `Person` alone has dozens of properties) and reports any requested
  property that does not exist on the type;
- **pre-fills** the schema's `configuration.jsonld` block (`@vocab`,
  class IRI, per-property term map) per the
  [JSON-LD output](./json-ld.md) contract — so JSON-LD output of the
  schema's objects is Schema.org-conformant with zero manual mapping.

| Schema.org range | JSON Schema |
|---|---|
| `Text` | `string` |
| `Number` / `Float` | `number` |
| `Integer` | `integer` |
| `Boolean` | `boolean` |
| `Date` | `string` / `format: date` |
| `DateTime` | `string` / `format: date-time` |
| `Time` | `string` / `format: time` |
| `URL` | `string` / `format: uri` |
| object-typed range (a class) | `string` / `format: uri` (a reference, never a recursive import) |
| multi-type range | the most permissive member (string wins) |

```bash
# Discover importable types
GET /api/schema-import/schema.org/types?q=person

# Import Person with a property subset into a register
POST /api/schema-import/schema.org
{ "reference": "Person",
  "propertySubset": ["givenName", "familyName", "email", "birthDate"],
  "targetRegister": 42 }
```

An unknown type reference returns **404** naming the reference.

### GGM import

Reference a GGM objecttype by id or Dutch name. The importer preserves
the Dutch metadata verbatim (objecttype name/definition → schema
title/description; each attribuutsoort name/definition → property
title/description), maps attribute types per the table below, turns a
referentielijst (with values present) into `enum`, and renders relations
as **single reference properties** (never recursive imports).

| GGM type | JSON Schema |
|---|---|
| tekst | `string` |
| geheel getal | `integer` |
| decimaal | `number` |
| boolean | `boolean` |
| datum | `string` / `format: date` |
| datumtijd | `string` / `format: date-time` |
| relatie | `string` / `format: uri` (reference) |

GGM can also be imported from an **uploaded GGM export** (admin-only),
normalised through the same intermediate as a provider import;
provenance then points at the upload.

### Dialect detection on upload

The existing `POST /api/schemas/upload` (and `PUT /api/schemas/{id}/upload`)
ingestion path accepts an optional `dialect` parameter
(`json-schema` | `openapi` | `schema.org` | `ggm`). When absent, the
dialect is **detected** from unambiguous structural markers:

- `$schema` / a JSON-Schema shape → `json-schema`
- `openapi` + `components` → `openapi`
- `@context` referencing schema.org → `schema.org`
- GGM export markers → `ggm`

An explicit `dialect` always wins. **Input matching no dialect now fails
with HTTP 422** (listing the supported dialects) instead of being
silently mis-ingested as JSON Schema. Existing JSON Schema and OpenAPI
uploads behave exactly as before.


## What schema import does not do

- It imports **schemas**, not object data.
- SHACL shapes are read as an import mapping. They are not used to validate objects.
- There is no SPARQL.
- There is no RDF output other than the existing JSON-LD read side (see [JSON-LD output](./json-ld.md)).
- Applying an update from the source always needs a person.

## Coming

These parts are in open stories and are not described as available yet:
the import wizard and admin section in the UI, JSON Schema and DON reading
details, OpenAPI documents, Objecttypen API instances, Turtle and JSON-LD
files with SHACL shapes, and GGM relations and inheritance. The provider kinds
for them can already be stored; this page will describe each one when its
story is merged.

## Schema providers

A schema provider is a source that schemas are imported from. It records
how to reach the source (its kind), how to read it (its dialect), the
kind-specific settings, the licence and the slug prefix. A provider never
stores a credential, only whether one is needed.

Three presets are available: `don` (the developer.overheid.nl schemas, kind
`json-schema-tree`), `ggm` (kind `ggm-release`) and `schemaorg` (kind
`rdf-vocabulary`). An administrator can add custom providers of these kinds:
`json-schema-url`, `json-schema-tree`, `openapi-document`, `objecttypen-api`
and `rdf-vocabulary`.

| Request | What it does |
|---|---|
| `GET /api/schema-providers` | Lists the providers. Open to every user. |
| `POST /api/schema-providers` | Adds a custom provider. Admin only. |
| `PUT /api/schema-providers/{id}` | Changes a custom provider. Admin only. |
| `DELETE /api/schema-providers/{id}` | Removes a custom provider. Admin only. |
| `POST /api/schema-providers/{id}/probe` | Checks that the source can be reached. |
| `GET /api/schema-providers/{id}/browse` | Lists what the source offers. |
| `POST /api/schema-providers/{id}/preview` | Shows what an import would create. |
| `POST /api/schema-providers/{id}/import` | Imports the chosen schemas. |

Imports from a provider fetch the source over the network. Fetching goes
through a URL guard, and the result is kept in a cache. Imports from a
provider record their provenance and can be updated from the source in the
same way as the imports above.

## What schema import does not do

- It imports schemas, not object data.
- It does not validate objects against the source. The source only shapes the schema.
- JSON-LD output stays the read-side output described in [JSON-LD](./json-ld.md).

## Authorization

All import endpoints are **admin-gated** (the same authority as creating a
schema): the Nextcloud SecurityMiddleware rejects non-admins before the
controller runs.
