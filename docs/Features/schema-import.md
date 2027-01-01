---
title: Schema Import from Standards
sidebar_position: 31
description: Import register schemas from external sources. Schema providers, Objecttypen API instances, Schema.org types and GGM objecttypes, with a reference plan, import provenance, a nightly source check and guarded update from source.
keywords:
  - Open Register
  - Schema Import
  - Schema.org
  - GGM
  - Objecttypen
  - Schema provider
  - Gemeentelijk Gegevensmodel
  - JSON-LD
---

# Schema import from external sources

OpenRegister can build a register schema **from an external source**
instead of you writing the JSON Schema by hand. A source is either a
**schema provider** (a place OpenRegister fetches from, such as an
Objecttypen API instance) or one of the two bundled standards,
[Schema.org](https://schema.org/) and **GGM** (the VNG *Gemeentelijk
Gegevensmodel*).

This page describes what is available on `main`. Parts that are still
being built are listed under [Coming](#coming), so you can tell what you
can rely on today.

## What works today

| Source | How it is read | Network at import time |
|---|---|---|
| Objecttypen API instance | Live, through a schema provider | Yes, to the provider's host only |
| Schema.org types | Bundled, versioned snapshot in the app | No |
| GGM objecttypes | Bundled, versioned snapshot in the app | No |

The bundled snapshots live in `lib/Resources/schemaorg/` and
`lib/Resources/ggm/`, so those two imports are deterministic and need no
network egress. Providers are the live path: they fetch over HTTPS
through one guarded fetcher (see [Fetching](#fetching)).

## Schema providers

A **schema provider** is a configured source of schemas. Three presets are
declared in code: `don` (Developer Overheid schema register, beta),
`ggm` (GGM v3.0.0) and `schemaorg` (Schema.org). A release can correct a
preset's URLs without a data migration; only whether a preset is turned on
and its credential are stored. You can also add **custom providers** of the
kinds `json-schema-url`, `json-schema-tree`, `openapi-document`,
`objecttypen-api` and `rdf-vocabulary`.

A provider record carries a title, a kind, whether it is enabled, the
settings for its kind, the licence of what it serves (SPDX id, name, URL,
attribution), a slug prefix for imported schemas, and an optional
credential. The credential is write-only: the API shows only whether one is
stored, never the value, and it is only sent to the host the provider names.

An administrator manages providers in the admin settings, section **Schema
providers**: add, edit, turn on or off, test the connection and remove
(custom providers only; presets cannot be removed). Everyone can list the
enabled providers; only administrators change them.

```bash
# List providers (enabled ones for users, all for admins)
GET /api/schema-providers

# Add a custom Objecttypen provider (admin)
POST /api/schema-providers
{ "title": "Gemeente Voorbeeld objecttypen",
  "kind": "objecttypen-api",
  "config": { "baseUrl": "https://objecttypen.example.nl" },
  "license": { "spdx": "EUPL-1.2" },
  "secret": "<api token>" }

# Test it, browse it, preview one reference, then import
POST /api/schema-providers/{id}/probe
GET  /api/schema-providers/{id}/browse?q=persoon
POST /api/schema-providers/{id}/preview
POST /api/schema-providers/{id}/import
```

`preview` maps the reference and shows the result without writing
anything. `import` writes the schemas and returns a count in, count out
report (see [The drop report](#the-drop-report)).

## Fetching

One guarded fetcher is the only code that opens a connection for schema
import.

- Every URL, and every redirect target, must be a public address. A
  request to a private or internal address is refused with `unsafe_url`.
- At most 3 redirects, a 10 second connect timeout, a 30 second total
  timeout, and an 8 MiB cap on the body (`document_too_large`, HTTP 422).
- Responses are cached for at most an hour. Import and update from source
  always revalidate.
- If the provider is down, you get `provider_unreachable` (HTTP 502). A
  cached copy is never served in its place.
- A rejected credential gives `provider_auth_failed` (HTTP 502) and names
  which credential to check.

Failures always have the shape `{ "error": "<code>", "message": "<a
sentence you can act on>", "detail": {} }`. Errors never repeat what the
upstream server sent, and never contain a secret.

Never set the `OPENREGISTER_SCHEMA_IMPORT_FIXTURES` environment variable on a
production server. It is for test runs: it makes schema import answer every
fetch from the checked-in fixture files in that directory, so no real provider
is ever reached and imports only see the test documents.

## The reference plan

A source schema often points at other schemas. Before a batch import writes
anything, each such reference needs a decision:

- **Import too**: the referenced schema is imported in the same batch.
- **Use existing schema**: the reference is bound to a schema you already
  have. OpenRegister suggests this when a local schema was imported from the
  same URL.
- **Inline**: the referenced definition is copied into the property.

An import that leaves a reference undecided is refused with
`reference_plan_required` (HTTP 409). A reference to something that cannot
be fetched is kept as a plain string, with the original reference stored in
`x-source-ref`, so nothing is lost silently. A reference cycle is closed by
binding to the schema already in the batch, and the chain stops at depth 5
with a warning.

## Objecttypen API

An Objecttypen API instance is a provider of kind `objecttypen-api`. Set its
`baseUrl` and, if the instance needs one, a token (sent as `Authorization:
Token <token>`). Browse lists the objecttypes, and each objecttype has
versions. You pick a version, and the importer maps that version's JSON
Schema. The objecttype's name, plural name and description become the
schema's title and description, and the version number is recorded as the
upstream version.

## Schema.org import (bundled)

Reference a type by IRI (`https://schema.org/Person`) or bare name
(`Person`). The importer:

- maps each Schema.org property to a JSON Schema property, carrying its
  description over;
- maps Schema.org datatypes to JSON Schema types/formats (see the table
  below);
- imports the type's **direct** properties by default; ancestor
  (inherited) properties are added only when `includeAncestors` is set;
- accepts an optional `propertySubset` (Schema.org types are large,
  `Person` alone has dozens of properties) and reports any requested
  property that does not exist on the type;
- **pre-fills** the schema's `configuration.jsonld` block (`@vocab`,
  class IRI, per-property term map) per the
  [JSON-LD output](./json-ld.md) contract, so JSON-LD output of the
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

## GGM import (bundled)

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
normalised through the same intermediate that the bundled snapshot uses;
provenance then points at the upload. The bundled snapshot is produced by
`tools/generate-ggm-snapshot.php` from a published GGM release.
Relations come in as single reference properties; the model's required
fields and inheritance are not read yet (see [Coming](#coming)).

## Dialect detection on upload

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

## Provenance and update from source

Every imported schema records, in `configuration.importSource`, the
dialect, the source (provider and reference), the upstream version, the
licence, who imported it and when, and the **imported baseline** property
definitions. Updating from the source uses a three-way merge that never
silently destroys local work.

- `GET /api/schemas/{id}/source-update` checks the source and returns the
  diff and whether the update is safe or breaking. It writes nothing except
  the time of the last check.
- `POST /api/schemas/{id}/reimport` returns a **diff preview** (added,
  removed, changed, kept local, conflicts) by default. Pass `apply: true`
  to persist it.
- **Locally added** properties are kept. **Locally changed** properties
  whose source did not change are kept.
- A property changed **both** locally and in the source is a **conflict**.
  Every conflict needs one decision: list its name in `resolvedConflicts`
  to take the source value, or in `keptConflicts` to **keep local**. An
  undecided conflict answers `conflicts_unresolved` (HTTP 409). A name that
  is no conflict answers `unknown_conflict` (HTTP 422).
- The apply goes through the standard schema update path, so the
  [schema versioning](https://github.com/ConductionNL/openregister/blob/main/openspec/specs/schema-migration/spec.md)
  version bump, changelog and breaking-change gate apply as for any other
  update. A breaking merge needs `acknowledgeBreaking`.
- A property you excluded at import stays excluded on update.

An update is never applied without a person asking for it.

## The nightly check

A background job checks every imported schema against its source once a
day. It never applies anything. It groups schemas by provider and by
source document, so a document used by ten schemas is fetched once, and it
sends conditional requests, so an unchanged source costs almost nothing.
Each provider has a request budget per run (30 by default); schemas left
over are picked up first the next night. When the fresh source differs from
the baseline, the schema is marked "update available".

The job is on by default. An administrator turns it off in the admin
settings section Schema providers, or with `PUT
/api/schema-provider-settings/nightly-check` and `{ "enabled": false }`.
The stored setting is the app config key `schema_import_nightly_check`.
While it is off the job makes no request and writes nothing.

## The drop report

Every batch import answers with a count in, count out report:

```json
{ "requested": 12,
  "created": [ ... ],
  "updated": [ ... ],
  "skipped": [ { "reference": "...", "reason": "..." } ],
  "dropped": [ { "reference": "...", "reason": "...", "path": "..." } ] }
```

A batch of 12 that lands 11 says so and names the one that is missing,
with the reason.

## Mapping limits

The importers keep to what OpenRegister accepts, so a schema is never
rejected whole for one property.

- **No type unions.** `["string", "null"]` becomes the first non-null
  type. Nullability is not carried over, and the preview says so.
- **Only allowed string formats.** An unknown `format` is moved to
  `x-source-format` with a warning.
- **Unknown keys go under `x-`.** Anything OpenRegister does not know is
  kept as an `x-` key on the property rather than dropped silently.
- **Required only when the source says so.** Schema.org has no
  cardinality, so it never marks a property required.
- **No presentation hints** (widgets, textareas). Those belong in the
  manifest.

## What schema import does not do

- It is **import only**. It creates schemas, not object data.
- SHACL shapes, where supported, are read as an **import mapping**. They
  are not used to validate objects.
- There is **no SPARQL** support.
- OpenRegister writes **no RDF** other than the existing read-side
  [JSON-LD output](./json-ld.md).
- **Applying an update always needs a person.** The nightly check only
  flags.

## Coming

These parts are in progress and are not yet on `main`, so do not rely on
them. This page is extended as each one merges.

- The import wizard and the Source panel on the schema page.
- JSON Schema URLs, GitHub folders (including the DON preset) and OpenAPI
  documents as live providers.
- Turtle and JSON-LD vocabularies as import sources, with SHACL shapes
  preferred over RDFS and OWL.
- Schema.org imported from the live vocabulary instead of the bundled
  snapshot, and GGM v3.0.0 imported live with relations, required fields
  and inheritance.
- Keeping the bundled snapshots only as test fixtures once the live path
  replaces them.

## Authorization

The older `/api/schema-import/...` endpoints are **admin-gated** (the same
authority as creating a schema): the Nextcloud SecurityMiddleware rejects
non-admins before the controller runs.

For providers, listing, browsing, previewing and importing are open to signed-in
users, and an import needs the right to create schemas on the target register; adding, changing, testing and removing a
provider is admin only.
