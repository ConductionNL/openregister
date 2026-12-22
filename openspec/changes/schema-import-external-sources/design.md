# Design: schema import from external sources

Paths are relative to the openregister app root. Facts about the current code were verified on `main` 3a93ed633ff (22 Dec 2026); facts about the external sources on the same day.

## 1. Reuse analysis

| Exists | Where | Kept, changed or retired |
|---|---|---|
| Dialect registry `SchemaImportService::register()`, `importerFor()`, `importableDialects()` | `lib/Service/SchemaImport/SchemaImportService.php` | Kept. Importers stay keyed by dialect; a provider names its dialect. |
| `SchemaDialectImporter` (`dialect`, `discover`, `import`, `snapshotVersion`) | `SchemaDialectImporter.php` | Changed in place (section 3). Only two in-repo implementers; no fleet app implements it (grep over apps-extra, 22 Dec). |
| `DialectDetector` (json-schema, openapi, schema.org, ggm) | `DialectDetector.php` | Kept. Gains `objecttypen` (a document with `jsonSchema` and `objectType` keys) and stays conservative. |
| `SchemaOrgImporter` + `SchemaOrgSnapshot` | | Importer kept, snapshot class becomes `SchemaOrgVocabulary` constructed from a fetched JSON-LD document instead of a file path. The mapping tables are unchanged. |
| `GgmImporter` + `GgmSnapshot` + `GgmUpload` | | Importer rewritten over GGM v3.0.0 JSON Schema plus Turtle (section 6). `GgmSnapshot`, `GgmUpload` and `tools/generate-ggm-snapshot.php` retired. |
| `ThreeWayMerge`, `MergeInstruction`, `SourceUpdate`, `ImportedSchema`, `ImportOptions` | | Kept. `ImportedSchema` gains `warnings` and `references`; `ImportOptions` gains `include`, `referencePlan`, `slug`, `title`. |
| `BundledImporters` | | Retired from production DI. Its fixture-root variant `at($root)` moves to `tests/`. |
| `configuration.importSource` vocabulary entry | `lib/Db/Schema/ConfigurationEntryRules.php:120` | Kept, block extended (section 4). |
| `SafeFetchUrl::assert` | `lib/Service/Security/SafeFetchUrl.php` | Reused by the one fetcher. |
| `UploadService::processUrlUpload()` sets `Schema::source` | `lib/Files/Service/UploadService.php:265` | Unchanged; the importer sets the same field so old and new imports read alike. |
| Admin token storage `github_api_token` in `IAppConfig` | `lib/Controller/Settings/ApiTokenSettingsController.php:55` | Reused as the GitHub token for tree listings when a provider has no token of its own. |
| Admin settings tabs and sections | `src/views/settings/adminTabFragment.js`, `Settings.vue` | New section `schema-providers` under tab `integrations`. |
| `ConnectionTestIcon.vue` | `src/views/settings/sections/` | Reused for "Test connection". |
| Schema update path: classification, `acknowledgeBreaking`, changelog | `SchemasController::update()` region 2118 | Reused by the apply step of update-from-source. |
| `PropertyValidatorHandler::STRING_FORMATS` | `lib/Service/Schemas/PropertyValidatorHandler.php:204` | The only format allowlist the mapper consults. |
| `Db\Source` (data sync source: databaseUrl, syncEnabled...) | `lib/Db/Source.php` | Not touched. |

## 2. Naming: why *schema provider*, not *schema source* or *schema catalogue*

Three names were weighed for the thing an administrator configures and a user picks in the wizard.

- **Source.** `OCA\OpenRegister\Db\Source` is a data synchronisation source with `databaseUrl`, `syncSchedule` and friends, and `Schema::source` is a free string holding an upload URL. A third meaning of "source" in the same app, in the same admin UI, is a support ticket waiting to happen.
- **Catalogue.** `Schema::catalogue` already holds publication (DCAT-like) metadata, and "catalogue" is also OpenCatalogi's domain word.
- **Provider.** OpenRegister already uses the word for an external party that supplies something: `DeclaredCredentialProviders`, `x-openregister-object-source.provider`, `SemanticTypeResolver` "provider". It carries no clash in `lib/Db`.

So: entity `SchemaProvider`, admin section "Schema providers", wizard step "Choose a provider". The provenance block keeps its existing key `importSource` because renaming a vocabulary key that three consumers read buys nothing.

## 3. Provider model and adapter model

### 3.1 The provider record

Stored as one JSON list in `IAppConfig` key `openregister/schema_providers` (lazy), secrets in separate keys `openregister/schema_provider_secret_<id>` written with `sensitive: true`. No table, no mapper, no migration: the list is admin-only, small (presets plus a handful of custom entries), and this mirrors how `github_api_token` is kept. The store class is `SchemaProviderStore` (`list()`, `get(id)`, `save()`, `delete()`, `secretFor(id)`), and nothing outside it reads the secret key.

```json
{
  "id": "don",
  "preset": "don",
  "kind": "json-schema-tree",
  "dialect": "json-schema",
  "title": "Developer Overheid (DON) schema register",
  "enabled": true,
  "config": {
    "repository": "developer-overheid-nl/don-static",
    "ref": "main",
    "path": "assets/schemas",
    "fetchBase": "https://static.developer.overheid.nl/schemas/",
    "idRewrite": { "from": "https://schemas.developer.overheid.nl/", "to": "https://static.developer.overheid.nl/" },
    "listingApi": "https://api.developer.overheid.nl/schema-register/v1/schemas"
  },
  "license": { "spdx": "EUPL-1.2", "name": "European Union Public Licence 1.2", "url": "https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12", "attribution": "Developer Overheid, schemas.developer.overheid.nl" },
  "hasSecret": false,
  "secretLabel": "API key (optional, enables the search API)"
}
```

Presets `don`, `ggm`, `schemaorg` are declared in PHP (`SchemaProviderPresets`), merged over the stored list at read time, so a preset's URLs can be corrected in a release without a data migration; only `enabled` and the secret of a preset are stored. Custom providers store the whole record. The API never returns a secret; it returns `hasSecret`.

### 3.2 Kinds and dialects

| Kind (how to reach it) | Dialect (how to read it) | Browse shape | Reference the user imports |
|---|---|---|---|
| `json-schema-url` (one document) | `json-schema` | one entry, or one per `$defs` member | the URL, or `url#/$defs/Name` |
| `json-schema-tree` (GitHub repo folder, DON preset) | `json-schema` | folder tree, one entry per `*.json` / `*.schema.json` | the resolved fetch URL |
| `openapi-document` | `openapi` | list of `components.schemas` | `url#/components/schemas/Name` |
| `objecttypen-api` | `objecttypen` | list of objecttypes, versions per objecttype | `/api/v2/objecttypes/{uuid}/versions/{n}` |
| `rdf-vocabulary` (schema.org preset) | `schema.org` | search over classes, parent shown | class IRI |
| `ggm-release` (GGM preset) | `ggm` | domain folder, diagram, class | `<tag>/<domain>/<diagram>#<Class>` |

The dialect registry is unchanged in shape: one importer per dialect. A provider hands its record to the importer. The interface becomes:

```php
interface SchemaDialectImporter {
    public function dialect(): string;
    /** Test reachability and credentials; never writes. */
    public function probe(SchemaProvider $provider): ProbeResult;
    /** Search or walk the provider. $query->path for trees, $query->q for search, $query->page. */
    public function browse(SchemaProvider $provider, BrowseQuery $query): BrowseResult;
    /** Map one reference without persisting. */
    public function import(SchemaProvider $provider, string $reference, ImportOptions $options): ImportedSchema;
    /** The upstream version the provider is at now (release tag, commit, ETag, or version date). */
    public function upstreamVersion(SchemaProvider $provider): UpstreamVersion;
}
```

`snapshotVersion()` is removed. `discover(string $query)` is replaced by `browse()`; the old `GET /api/schema-import/{dialect}/types` alias calls `browse()` on the preset provider of that dialect.

### 3.3 One fetcher

`SchemaDocumentFetcher::get(SchemaProvider $p, string $url, FetchOptions $o): FetchedDocument` is the only class that opens a socket in this feature.

- `SafeFetchUrl::assert($url)` before the request and again for every redirect target; redirects are followed manually, at most 3 hops; a hop to a non-public address fails the whole fetch.
- Credentials from `SchemaProviderStore::secretFor()` go into the header the kind declares (`X-Api-Key` for DON, `Authorization: Token <t>` for Objecttypen, `Authorization: Bearer <t>` for GitHub). A credential is only ever sent to the host the provider's `config` names.
- Timeouts 10 s connect, 30 s total; body cap 8 MiB (the schema.org JSON-LD is 1.5 MB); `Accept: application/schema+json, application/json, application/ld+json, text/turtle;q=0.8`.
- Cache: `ICacheFactory::createDistributed('openregister-schema-import')`, key = sha1(provider id, URL), value = body, ETag, Last-Modified, fetchedAt. TTL = `max-age` from the response, capped at 3,600 s, default 300 s when absent. A cached entry is revalidated with `If-None-Match` whenever the caller asks for `fresh: true`; browse uses the cache, import and update-from-source ask for `fresh`. A `304` counts as live. A fetch error with a cached body does **not** serve the cached body: the caller gets `provider_unreachable` and the UI says so.
- GitHub listings use the git trees API with `recursive=1` on the ref's commit SHA (one call per browse of a tree provider, cached for the TTL) and the `github_api_token` from admin settings when present, raising the unauthenticated 60 requests per hour limit.

### 3.4 Error model

Every failure is `{ "error": "<code>", "message": "<sentence a person can act on>", "detail": {...} }`.

| Code | HTTP | When |
|---|---|---|
| `provider_not_found` | 404 | unknown or disabled provider id |
| `provider_unreachable` | 502 | DNS, TCP, TLS, timeout, 5xx upstream; `detail.url`, `detail.status` |
| `provider_auth_failed` | 502 | upstream 401 or 403; `detail.secretLabel` tells which credential to check |
| `unsafe_url` | 400 | `SafeFetchUrl` refused a URL or a redirect hop; `detail.url` |
| `reference_not_found` | 404 | the reference is not in the provider (type, class, objecttype, path) |
| `document_too_large` | 422 | over the byte cap |
| `dialect_mismatch` | 422 | detector says the document is not what the provider's dialect expects |
| `ref_unresolvable` | 422 | a `$ref` resolves to nothing fetchable; `detail.ref`, `detail.resolvedUrl` |
| `reference_plan_required` | 409 | import called with unresolved external references and no plan |
| `breaking_change` | 409 | the update path classified the merge as breaking and `acknowledgeBreaking` is absent (same shape as `SchemasController::update()`) |
| `validation_failed` | 422 | the mapped schema was refused by `PropertyValidatorHandler`; `detail.errors` names paths |

Errors never echo the upstream body or a secret.

## 4. Provenance: `configuration.importSource`, extended

Weighed: promote provenance to columns on `oc_openregister_schemas`. Against: a migration for values only one path writes; the existing spec says "in its configuration"; three readers (`ThreeWayMerge` via `SchemaImportService::baselineOf`, `PersonalStateMigrator`, the shipped-baseline guard tests) already read this block; a "schemas from provider X" filter is one JSON path query. For: nothing a JSON block cannot do. Decision: keep the block, extend it, set `Schema::source` to `upstream.url` so `UploadSchema` imports and provider imports look alike in lists and in `GET /api/schemas`.

```json
"importSource": {
  "dialect": "json-schema",
  "provider": "don",
  "reference": "https://static.developer.overheid.nl/schemas/don/api",
  "upstream": {
    "url": "https://static.developer.overheid.nl/schemas/don/api",
    "iri": "https://schemas.developer.overheid.nl/schemas/don/api",
    "version": "2026-12-16",
    "etag": "\"6a1f...\"",
    "commit": "9b2c4e1",
    "fetchedAt": "2026-12-22T10:04:11+00:00"
  },
  "license": { "spdx": "EUPL-1.2", "name": "...", "url": "...", "attribution": "..." },
  "importedAt": "2026-12-22T10:04:12+00:00",
  "importedBy": "sanne",
  "include": ["contact", "title", "summary"],
  "references": { "organisation": { "mode": "imported", "schema": "don-organisation" }, "lifecycle": { "mode": "bound", "schema": "api-lifecycle" } },
  "baseline": { "...property definitions as imported, before local edits..." },
  "lastCheck": { "at": "2026-12-22T10:04:12+00:00", "upstreamVersion": "2026-12-16", "updateAvailable": false }
}
```

`upstream.version` is what the provider can give: a release tag (GGM `v3.0.0`), the schema.org `/version/<v>/` number, a GitHub commit date and SHA (DON), an Objecttypen `version` integer, or the ETag or `Last-Modified` for a bare URL. `importedBy` is the Nextcloud user id.

**Migration (repair step `MigrateImportSourceSnapshots`, idempotent):** every schema whose `importSource` has `snapshotVersion` and no `provider` gets `provider` = `schemaorg` or `ggm` by dialect, `upstream.version` = the snapshot's release (`27.01`, `2.2.0`), `upstream.url` = the preset's document URL, `license` from the preset. `snapshotVersion` is kept for one release and then dropped. The GGM 2.2.0 toy ids (`INGESCHREVEN_PERSOON`) do not exist in v3.0.0, so "Check for updates" on such a schema answers `reference_not_found` with the hint "Bind this schema to a class in GGM v3.0.0", which the Source panel offers as **Relink** (opens the wizard at step 2 for that provider, result written to `reference` and `baseline` is rebuilt from the chosen class with the current properties kept local).

## 5. `$ref` resolution and the reference plan

`RefResolver` runs in the mapper after the document is fetched and before OpenRegister mapping.

1. **Base URI.** `$id` when present, else the fetch URL. DON documents carry `$id: https://schemas.developer.overheid.nl/...` which 404s; the provider's `idRewrite` is applied to every URL derived from `$id`, so `{"$ref": "organisation"}` becomes `https://static.developer.overheid.nl/schemas/don/organisation` and `"../adr/2.2/problemdetails"` becomes `https://static.developer.overheid.nl/schemas/adr/2.2/problemdetails`.
2. **Local refs.** `#/$defs/X`, `#/definitions/X`, `#/components/schemas/X`: resolved in the document. A referenced definition that is not an object (a string with `enum`, a `format` wrapper) is **inlined**. A referenced object definition becomes a *reference* (next point) unless the user chooses inline in the plan.
3. **External or object refs** become entries in `ImportedSchema::references`: `{ property, ref, resolvedUrl, title, suggested: imported|bound|inline, boundTo?: slug }`. `suggested` is `bound` when a local schema exists whose `importSource.upstream.url` equals `resolvedUrl` (or whose `source` equals it, covering `UploadSchema` imports), otherwise `imported`.
4. **The plan.** The wizard shows the references and lets the user set each to *Import too*, *Use existing schema* (NcSelect over local schemas) or *Inline*. `POST .../import` takes `referencePlan` and refuses with `reference_plan_required` when a reference is left undecided. Imported referenced schemas are resolved recursively with the same rules; `visited` is keyed by `resolvedUrl`; a cycle (A refers to B refers to A) is closed by binding to the schema already in the batch, so a batch never imports a URL twice and never recurses forever. Depth cap 5, reported as a warning when hit.
5. **Relation shape.** A reference becomes an OpenRegister relation property: `{"type": "string", "format": "uuid", "$ref": "<local slug>", "objectConfiguration": {"handling": "related-object"}, "title": ..., "description": ...}`; an array of references becomes `{"type": "array", "items": {"type": "string", "format": "uuid", "$ref": "<slug>", "objectConfiguration": {"handling": "related-object"}}}`. The build lane verifies this shape against `ValidateObject` (line 519 `items {"$ref": "<slug>", "format": "uuid"}` and line 700 `related-object`) and the EditSchemaProperty relation UI before writing it.
6. **Never fetched:** a `$ref` whose resolved URL fails `SafeFetchUrl`, or whose host is not the provider's host and not on the provider's `allowedHosts` list (presets: DON allows `static.developer.overheid.nl`; a custom provider allows its own host only, the admin can add hosts). Such a ref is reported as `ref_unresolvable` in the preview and the property is kept as a plain string with `x-source-ref` holding the original ref, so nothing is silently lost.

**Related fix, separate PR:** `ValidateObject::externalSchema()` (`lib/Service/Object/ValidateObject.php:2124`) does `new Client()` and `get()` with no `SafeFetchUrl::assert`, no redirect limit and no size cap when `allowExternalSchemas` is on. It moves onto `SchemaDocumentFetcher` with no provider (so no credentials) and the same guards. Not part of this change's spec; listed as lane L8 because it is the same class of hole.

## 6. GGM v3.0.0

What the repository offers (verified 22 Dec 2026): `v3.0.0/jsonschema/<NN Domein>/<Sub>/<Diagram>.json`, 146 files, each with `title`, `description`, `$defs` (one object per UML class), no `$id`, no `$ref`, no `required`, no type arrays; properties carry `type`, `format` (`date`), `maxLength`, `enum`, `description`. Relations, cardinality and required live only in `v3.0.0/linked data/<domein-slug>/<sub>/<diagram>.ttl` (300 KB per diagram): `mim:Relatiesoort` with `rdfs:domain`, `rdfs:range`, `mim:kardinaliteit` ("1..1", "0..*") and `rdfs:label`; `mim:Attribuutsoort` with `rdfs:domain`, `rdfs:range xsd:*`, `mim:kardinaliteit`, `mim:lengte`; `mim:Enumeratiewaarde`.

Decisions:

- **Browse** is the folder tree: domain (12), sub-folder, diagram, class. One trees API call per browse, cached. Folder and file names contain spaces and commas; they are percent-encoded once for raw fetches and shown decoded.
- **Class identity** is the `$defs` title. 1,506 definitions, 798 distinct titles. When a title appears in several diagrams the importer unions the property sets; if the same property name has a different definition across diagrams the preview shows a warning "defined differently in <diagram>" and keeps the definition from the diagram the user picked. The reference is `v3.0.0/<domain>/<diagram>#<Class>`, so provenance names the diagram the user chose.
- **Relations and required from Turtle**, scoped: only the `.ttl` of the picked diagram is fetched. A purpose-built reader (`GgmTurtleReader`) extracts triples for the three MIM classes above; the files are machine-generated and regular, so a full Turtle parser is not needed and no new composer dependency is added. Subject local name lowercased matches a `$defs` title lowercased (`nummeraanduiding` to `Nummeraanduiding`). A relation becomes a relation property named by the relation IRI's last segment in camelCase (`ligt-in-buurt` to `ligtInBuurt`), with the `rdfs:label` as title; upper bound `*` or `n` makes it an array; a lower bound of 1 on a relation or an attribute puts the name in `required`. The range class becomes a reference in the plan (section 5), suggested `bound` when a local schema already imported that class, else `imported`.
- **Scope cut:** `mim:Gegevensgroep`, generalisation (`rdfs:subClassOf`) and the model-wide `Gemeentelijk Gegevensmodel Linked Data.ttl` are not read in this change. Inherited attributes therefore come only from what the diagram's JSON Schema flattened into the class. Listed as an open question.
- `ConductionNL/ggm-openregister` (v2.5.0 conversion) is not used; it is older than the source and encodes relations by hand.

## 7. The other providers

- **DON (`json-schema-tree`, `json-schema`).** Browse: tree of `developer-overheid-nl/don-static` at `assets/schemas/**.schema.json` through the trees API (no key needed); when a DON API key is stored, search uses `schema-register/v1/schemas?q=` instead. Fetch: `fetchBase + path` with `Accept: application/schema+json`. The seven current schemas are JSON Schema 2020-12 with relative refs; `$id` rewrite per section 5. `upstream.version` = commit date and SHA of the tree. The site is beta; the preset records `config.beta: true` and the wizard shows the sentence "This provider is in beta, its URLs may change."
- **schema.org (`rdf-vocabulary`, `schema.org`).** Document `https://schema.org/version/latest/schemaorg-current-https.jsonld` (1.5 MB, CORS *), pinned by reading `schemaVersion` from the document and storing `upstream.url` as `/version/<v>/...` so update-from-source compares releases. `SchemaOrgVocabulary` is the parsed graph; the mapping stays what `SchemaOrgImporter` does today (direct properties by default, ancestors opt-in, datatype table, `supersededBy` skipped, Enumeration members to `enum`, class ranges to references in the plan). Marker: `configuration['x-schema-org'] = 'schema:Person'` as `SeedDirectoryVirtualSchemas` writes it, plus the existing `configuration.jsonld` block.
- **Objecttypen API (`objecttypen-api`, `objecttypen`).** Config: `baseUrl`, token (sensitive). Browse: `GET /api/v2/objecttypes?page=` then `GET /api/v2/objecttypes/{uuid}/versions`; the user picks a version (default: latest published). Import: the version's `jsonSchema`, run through the `json-schema` mapper; `upstream.version` = the version integer; `upstream.url` = the version URL. The objecttype `name`, `namePlural` and `description` become title and description.
- **OpenAPI (`openapi-document`, `openapi`).** Browse: `components.schemas` keys. Import: the chosen component with `#/components/schemas/*` refs handled as local refs. `nullable: true` (OAS 3.0) is dropped, not turned into a type union.
- **JSON Schema URL (`json-schema-url`).** One document; `$defs` members are offered as a tree under the document.

## 8. Mapping to OpenRegister: the guard rails

Each rule names the trap it prevents, with the memory it comes from.

1. **No type unions.** `"type": ["string", "null"]` on one property drops the *whole schema* from an OpenRegister import, silently (memory `a-union-type-silently-drops-the-whole-schema`). The mapper takes the first non-null member and omits nullability; `nullable: true` is dropped. Warning: "nullable expressed by omitting the value".
2. **Formats only from the allowlist.** `PropertyValidatorHandler::STRING_FORMATS` is consulted at mapping time (the class constant, not a copy). A `format` not in it is moved to `x-source-format` with a warning. A rejected schema is otherwise not imported at all (memory `openregister-rejects-unknown-string-formats`).
3. **Adding a `format` is breaking.** OpenRegister classifies a new `format` on an existing property as `constraint_tightened` and answers 409 (memory `adding-format-to-a-property-is-a-breaking-schema-change`). Update-from-source therefore runs the merged result through the same classifier before showing the diff, marks the breaking rows, and the apply button reads "Apply breaking update" with `acknowledgeBreaking`.
4. **The schema.org marker is `x-schema-org`** in `configuration`, a `schema:`-prefixed CURIE (memory `schemaorg-marker-convention`); `@type` is not written into a definition.
5. **Undeclared keys are dropped on save.** Anything the mapper wants to keep that OpenRegister does not know goes under an `x-` key on the property (`x-source-format`, `x-source-ref`, `x-source-cardinality`); unknown `x-openregister-*` keys are dropped silently, so the mapper never invents one.
6. **No presentation on the schema.** No `format: textarea`, no widget hints; those belong in a manifest's `fieldOverrides`.
7. **Count in, count out.** Every import call returns `{ requested: n, created: [...], updated: [...], skipped: [{reference, reason}], dropped: [{reference, reason, path}] }`. A batch of 12 that lands 11 says so, and names the one.
8. **Required only when the source says so.** JSON Schema `required`, Objecttypen `required`, GGM cardinality lower bound 1. Schema.org never (no cardinality).
9. **Titles and slugs.** Title from the source (`title`, GGM class title, schema.org label, Objecttypen `name`); slug proposed as kebab-case of the title, prefixed with the provider's `slugPrefix` when the admin set one (preset GGM: none, Ruben's apps keep slugs frozen, see memory). Collision with an existing slug in the target register is shown in step 4 and blocks import until changed or "update existing" is chosen (which routes through update-from-source).

## 9. Update from source

`GET /api/schemas/{id}/source-update` (check) fetches fresh, maps, runs `ThreeWayMerge::compute()` against `importSource.baseline` and the current properties, classifies the merged result with the schema update classifier, and returns `{ upstream: {version, fetchedAt, changed: bool}, diff: {added, removed, changed, keptLocal, conflicts}, classification: safe|breaking, breaking: [...] }`. It writes only `importSource.lastCheck`. `POST /api/schemas/{id}/reimport` (apply) takes `resolvedConflicts[]`, `acknowledgeBreaking`, `changeNotice`, persists through the standard update path (version bump, changelog, breaking gate, audit), refreshes `baseline`, `upstream` and `importedAt`, and keeps `include` so a property the user excluded at import stays excluded on update unless they add it. Optional nightly job `CheckSchemaSourcesJob`: one check per imported schema, records `lastCheck.updateAvailable`, never applies; the Source panel and the schemas list show an "Update available" badge.

## 10. UI

Components use `@conduction/nextcloud-vue` `Cn*` and Nextcloud `Nc*`; every modal is its own file under `src/modals/` (ADR-004); every `NcSelect` carries `inputLabel`; colours through NL Design tokens only; keyboard reachable with visible focus; WCAG 2.2 AA.

- **`src/modals/schema/ImportSchemaWizard.vue`** (`CnDialog`, five steps, `CnStepper` or the dialog's own step header if `CnStepper` is absent in the installed nc-vue, the build lane checks the export list):
  1. *Provider*: cards for enabled providers (title, kind, licence, beta note); a disabled preset shows "Turned off by your administrator".
  2. *Find*: search field plus result list, or a tree (`CnTree` if present, else a nested list with `aria-expanded`) for GGM and DON; each row shows title, path, property count. Objecttypen rows carry a version select (`NcSelect`, `inputLabel` "Version").
  3. *Preview*: table of mapped properties with an include checkbox per row, type, format, required, a warning column (format moved, nullable dropped, duplicate across diagrams), and the references list with the per-reference plan select (`inputLabel` "How to handle this reference"). Counts at the top: "32 properties, 30 included, 2 warnings, 3 references".
  4. *Target*: register `NcSelect` (`inputLabel` "Register"), slug `NcTextField` with collision check, title, licence sentence ("Licensed EUPL-1.2 by Developer Overheid. The licence and attribution are stored with the schema."), checkbox "Also import the 2 referenced schemas".
  5. *Result*: the count-in, count-out table with reasons, links to the created schemas, and "Import another".
  Entry points: `SchemasIndex.vue` secondary button "Import from provider" beside "Add schema" (the `CnTable` `#actions` slot, or a second button in the header if the slot is absent), and `RegisterDetail.vue` schemas panel "Import from provider" with the register preselected and locked.
- **Schema page, "Source" panel** on `SchemaDetails.vue` beside "Catalogue": provider, upstream version and link, licence, imported at and by, last check, badge "Update available" or "Up to date", buttons "Check for updates", "Update from source", "Relink" (only when the last check answered `reference_not_found`). A schema without `importSource` shows no panel. Action menu gains "Update from source".
- **`src/modals/schema/UpdateSchemaFromSource.vue`**: header with old and new upstream version, the classified diff as a table (property, change, local, upstream, decision), conflict rows with a radio "Keep local / Take upstream" per row, breaking rows marked, a `changeNotice` field, button "Apply update" or "Apply breaking update" (disabled until every conflict has a decision).
- **Admin, `src/views/settings/sections/SchemaProviders.vue`** under Integrations: a table of providers (title, kind, status toggle, credential state, last probe), "Add provider", row actions Edit, Test connection, Remove (custom only). **`src/modals/settings/EditSchemaProvider.vue`**: kind select (`inputLabel` "Kind"), fields per kind (URL; repository, ref, path; base URL; JSON-LD URL), licence fields (SPDX select with "Other", name, URL, attribution), credential field (write-only, shows "A credential is stored" and a "Replace" action), `allowedHosts`, "Test connection" with `ConnectionTestIcon`.
- **Text** follows the writing voice (short, person as subject, no em-dashes, sentence case). Empty state of the wizard's step 2: "Nothing found for 'persoon'. Try the Dutch or English name, or browse the folders."

## 11. API and auth posture

| Route | Posture | Guard in the body |
|---|---|---|
| `GET /api/schema-providers` | `NoAdminRequired` | returns enabled providers without secrets; admins also see disabled ones |
| `POST/PUT/DELETE /api/schema-providers[/{id}]` | admin (framework default) | presets: only `enabled` and the secret may change; `DELETE` refused for presets |
| `POST /api/schema-providers/{id}/probe` | admin | |
| `GET /api/schema-providers/{id}/browse?q=&path=&page=` | `NoAdminRequired` | the same right `SchemasController::create()` requires on the target register when `register` is given, else the right to create register-less schemas |
| `POST /api/schema-providers/{id}/preview` | `NoAdminRequired` | same as browse; writes nothing |
| `POST /api/schema-providers/{id}/import` | `NoAdminRequired` | create right on the target register; audit row per created schema |
| `GET /api/schemas/{id}/source-update` | `NoAdminRequired` | update right on the schema |
| `POST /api/schemas/{id}/reimport` | `NoAdminRequired` (was admin by default) | update right on the schema; `acknowledgeBreaking` as `SchemasController::update()` |
| `GET /api/schema-import/{dialect}/types`, `GET .../snapshot`, `POST /api/schema-import/{dialect}` | unchanged posture, deprecated | alias onto the preset provider of that dialect; `snapshot` returns `upstreamVersion`; removed next major |

The exact create-right check is the one `SchemasController::createSchema()` applies today; the build lane names the method in its tests rather than this document guessing it. Gate `no-admin-idor` requires the guard to be in the method body of every `NoAdminRequired` route.

## 12. Licensing and attribution

`importSource.license` is copied from the provider at import and shown in step 4 and in the Source panel. Presets: DON and GGM `EUPL-1.2`; schema.org `CC-BY-SA-3.0` with attribution "Schema.org, https://schema.org, CC BY-SA 3.0". A custom provider's licence is set by the admin (SPDX id from a short list plus "Other, name it"). The schema description is not altered; attribution lives in provenance and the API, where a publication layer (OpenCatalogi) can read it.

## 13. Snapshot retirement

- `BundledImporters::bundled()` leaves `Application` wiring. `BundledImporters::at($root)` moves to `tests/Unit/Service/SchemaImport/Support/FixtureImporters.php` so the existing mapping tests keep running against `tests/fixtures/schema-import/{schemaorg,ggm}` (the current 20 KB and 16 KB files, moved).
- `GgmSnapshot`, `GgmUpload`, `SchemaImportService::importGgmUpload()` and `tools/generate-ggm-snapshot.php` are deleted; the "GGM export upload" scenario in the spec is removed (MODIFIED requirement). The normalised intermediate was a shape nobody publishes.
- `lib/Resources/ggm` and `lib/Resources/schemaorg` are deleted from `lib/`.
- Repair step from section 4 runs on upgrade.

## 14. Risks

- **Rate limits.** GitHub trees unauthenticated: 60 per hour per IP. Mitigated by the TTL cache and the admin GitHub token. The wizard shows the `provider_unreachable` detail when a 403 rate-limit answer comes back ("GitHub limits anonymous requests; add a GitHub token under Access, API tokens").
- **DON is beta.** URL shape may change; the preset is PHP-declared so a release fixes it.
- **GGM Turtle regularity.** The reader is written for the generated shape; a malformed file produces a warning "relations could not be read for this diagram" and the import proceeds with attributes only. Never a silent drop.
- **Duplicate class titles in GGM.** Handled by union plus warning; the diagram is part of the reference.
- **Merge over an excluded property.** `include` is honoured on update; a new upstream property is offered as "added", unchecked when the user excluded siblings before. Documented in the spec scenario.
- **Interface change.** `SchemaDialectImporter` changes signature; only two in-repo implementers; no fleet implementers found.

## 15. Open questions for Ruben

1. GGM inheritance: read `rdfs:subClassOf` and the model-wide Turtle for inherited attributes in this change, or leave it to a follow-up (this design leaves it out)?
2. Nightly check job on by default, or off until an admin turns it on?
3. Should the deprecated `/api/schema-import/{dialect}` aliases live one release or go now (no fleet caller found)?
4. Provider configuration in app config (this design) or as an OpenRegister entity with a table, so it rides along in `ConfigurationService` exports (without secrets)?
5. Slug prefix per provider (`ggm-`, `don-`) on by default for presets, or off (plain `nummeraanduiding`)?
