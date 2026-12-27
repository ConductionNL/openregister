# Schema import from external sources, kept linked to the source

## Why

The `schema-import` capability (archived change `2026-06-14-schema-import-standards`) imports Schema.org types and GGM objecttypes from **bundled snapshots**. Measured on `main` at 3a93ed633ff (22 Dec 2026):

- `lib/Resources/schemaorg/` is 20 KB: a curated subset of Schema.org release 27.01 (eight types). Upstream is 30.1 with 1,016 classes.
- `lib/Resources/ggm/` is 16 KB: a hand-normalised toy of "GGM 2.2.0" with a handful of objecttypen. The real Gemeentelijk Gegevensmodel (Gemeente Delft) is at v3.0.0 (16 Dec 2026), 146 JSON Schema files, 1,506 class definitions.
- The DON schema register (schemas.developer.overheid.nl), the Objecttypen API and plain JSON Schema or OpenAPI documents at a URL cannot be imported through this path at all. `UploadSchema.vue` fetches one URL, writes the URL into the free string `Schema::source`, never resolves a `$ref`, and records no baseline to update from later.
- A snapshot is a copy that is out of date the day it is committed, and an administrator cannot tell from the UI which release they imported or whether the standard moved.

Ruben's decisions for this change (22 Dec 2026, binding):

1. **Live only.** Imports fetch from the source. Bundled snapshots stop being the source of truth. A short HTTP cache is allowed for browse performance; offline is a clear error, never a fallback.
2. **Local copy, updated from the source.** An imported schema is a local copy with first-class provenance. "Update from source" is a diff preview plus three-way merge that keeps local additions, through the normal schema update path (version bump, changelog, breaking-change gate).
3. **Presets plus custom.** A catalogue of schema providers: DON, GGM and schema.org as presets; administrators add a JSON Schema URL, a GitHub repository folder, an OpenAPI document or an Objecttypen API instance. Configured in admin settings only. Credentials are stored safely and never exported.
4. **The Objecttypen API is in scope** as a provider type.

## What changes

- **Schema providers** (`SchemaProvider`, stored in app config, secrets in sensitive keys): presets `don`, `ggm`, `schemaorg` plus custom providers of kind `json-schema-url`, `json-schema-tree`, `openapi-document`, `objecttypen-api`, `rdf-vocabulary`, `ggm-release`. Admin CRUD, enable/disable, test connection. The word *source* is already taken twice in OpenRegister (`Db\Source` = data sync source, `Schema::source` = a free URL string), so the entity is a *provider*; design.md justifies the name.
- **Live fetching** through one `SchemaDocumentFetcher`: `SafeFetchUrl::assert` on every URL and every redirect hop, ETag revalidation, a bounded cache, a byte cap, credentials injected per provider. The bundled snapshots are removed from production registration; their files move to test fixtures.
- **`$ref` resolution at import**: relative-to-`$id` with a per-provider host rewrite (DON), `#/$defs` and `#/components/schemas` local refs, cross-document refs resolved into a *reference plan* the user confirms: import the referenced schema too (with cycle detection), bind to an existing local schema, or inline a non-object definition. Relations become OpenRegister relation properties.
- **RDF as a first-class source**: a provider can point at a Turtle or JSON-LD document (URL or GitHub tree), and the wizard accepts a pasted or uploaded `.ttl`. SHACL shapes are preferred when present (cardinality to `required` and arrays, `sh:in` to `enum`, `sh:pattern`, `sh:maxLength`); otherwise RDFS/OWL classes and properties with `rdfs:domain`/`range`; `rdfs:subClassOf` becomes `allOf` to local parent schemas. Parsed with `sweetrdf/easyrdf` (BSD-3, PHP 8, verified on packagist 22 Dec 2026). schema.org rides on this path.
- **GGM v3.0.0**: classes from the JSON Schema `$defs`, de-duplicated across diagrams, with relations, cardinality and required from the diagram's Turtle (and the shapes file when present) through the RDF path, and inheritance from the model-wide Turtle's `rdfs:subClassOf`, parents imported or bound through the reference plan and linked with `allOf`.
- **Nightly check**: a background job marks imported schemas "Update available" with conditional requests and a per-provider budget; on by default, never applies anything; slug prefixes per preset (`ggm-`, `don-`, `schemaorg-`) on by default and editable.
- **Provenance** stays in `configuration.importSource` (already vocabulary-listed and already read by three consumers) and is extended with `provider`, `upstream` (url, iri, version, etag, commit, fetchedAt), `license` and the existing `baseline`. `Schema::source` is set to the upstream URL for compatibility. A repair step migrates existing `snapshotVersion` records.
- **Mapping guard rails** for OpenRegister: no type unions (nullable is expressed by omission), `format` only from `PropertyValidatorHandler::STRING_FORMATS` (others kept as `x-source-format`), the schema.org marker written as `configuration['x-schema-org']`, no presentation hints on the schema, and every bulk import reports schemas in versus schemas out with the reason for each drop.
- **UI**: an import wizard (`ImportSchemaWizard.vue`) reachable from the schemas index next to "Add schema" and from a register's schemas panel; a "Source" panel on the schema page with "Check for updates" and "Update from source" (`UpdateSchemaFromSource.vue`); an admin section "Schema providers" under the Integrations tab with `EditSchemaProvider.vue`.
- **API**: `/api/schema-providers/*` for admin CRUD, probe, browse, preview and import; `/api/schemas/{id}/source-update` for the check; the existing `/api/schemas/{id}/reimport` extended with `acknowledgeBreaking`. The `/api/schema-import/{dialect}/*` routes stay as thin aliases onto the preset providers for one release, then go.
- **Licensing**: `importSource.license` (SPDX id, name, URL, attribution text) per provider, shown in the wizard and the Source panel. EUPL-1.2 for DON and GGM, CC BY-SA 3.0 for schema.org.
- **Related security fix (separate PR)**: `ValidateObject::externalSchema()` does a raw Guzzle GET with no `SafeFetchUrl` check when `allowExternalSchemas` is on. It goes through the same fetcher.

## Out of scope

- Pushing local schema changes back upstream (publishing is `federated-config-sharing`).
- Importing object data from any of these providers (the Objecttypen API objects endpoint, DON API records).
- Automatic unattended updates from a provider. The check runs on request and, optionally, as a nightly job that only records "update available"; applying always needs a person.
- Any `/settings/user/openregister` page. Personal preferences are not involved.
- Editing the drawn boards into the design-system repository: the boards in `boards/` here are the hand-off; folding them into `screens-src/zuiddrecht/` is a design-system PR (lane L9 in tasks.md).

## Impact

- Spec `openspec/specs/schema-import/spec.md`: four requirements MODIFIED (Schema.org, GGM, discovery, provenance) to drop the snapshot wording; eight ADDED.
- Code: `lib/Service/SchemaImport/*` (interface extended, two importers rewritten over live documents, four new importers, fetcher, ref resolver, provider store), `lib/Controller/SchemaImportController.php` extended, new `SchemaProvidersController`, `appinfo/routes.php`, repair step, `lib/Settings/OpenRegisterAdmin.php` initial state, `src/modals/schema/ImportSchemaWizard.vue`, `src/modals/schema/UpdateSchemaFromSource.vue`, `src/modals/settings/EditSchemaProvider.vue`, `src/views/settings/sections/SchemaProviders.vue`, `src/views/schema/SchemasIndex.vue`, `src/views/register/RegisterDetail.vue`, `src/views/schema/SchemaDetails.vue`.
- Removed: `BundledImporters` from production wiring, `GgmSnapshot`, `SchemaOrgSnapshot`, `GgmUpload`, `lib/Resources/{ggm,schemaorg}` (to `tests/fixtures/schema-import/`), `tools/generate-ggm-snapshot.php`.
- New dependency: `sweetrdf/easyrdf` `^1.19` (BSD-3-Clause, PHP `^8.0`, transitive `ml/json-ld` MIT), verified on packagist.org 22 Dec 2026.
- New background job `CheckSchemaSourcesJob` (daily, on by default).
- Fleet: apps that call `POST /api/schema-import/{dialect}` (none found on 22 Dec 2026 in apps-extra; the build lane re-checks) keep working through the aliases for one release.

## Screens

See `screens.md`. Three boards drawn for this change: `openregister/OrSchemaImport`, `openregister/OrSchemaSource`, `openregister/OrAdminSchemaProviders`. The existing `openregister/OrSchema` board already draws a "Nieuw type uit een standaardmodel" dialog with the tabs schema.org, GGM (VNG), ZGW, Open Formulieren and "Eigen URL of bestand"; the wizard board supersedes that dialog and the OrSchema board gets a small fix in the same design-system PR (the dialog becomes the wizard's step 2).
