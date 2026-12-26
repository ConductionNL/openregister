# Design: schema import from external sources

Paths are relative to the openregister app root. Facts about the current code were verified on `main` 3a93ed633ff (22 Dec 2026); facts about the external sources on the same day.

## 1. Reuse analysis

| Exists | Where | Kept, changed or retired |
|---|---|---|
| Dialect registry `SchemaImportService::register()`, `importerFor()`, `importableDialects()` | `lib/Service/SchemaImport/SchemaImportService.php` | Kept. Importers stay keyed by dialect; a provider names its dialect. |
| `SchemaDialectImporter` (`dialect`, `discover`, `import`, `snapshotVersion`) | `SchemaDialectImporter.php` | Changed in place (section 3). Only two in-repo implementers; no fleet app implements it (grep over apps-extra, 22 Dec). |
| `DialectDetector` (json-schema, openapi, schema.org, ggm) | `DialectDetector.php` | Kept. Gains `objecttypen` (a document with `jsonSchema` and `objectType` keys) and stays conservative. |
| `SchemaOrgImporter` + `SchemaOrgSnapshot` | | Mapping tables kept as the schema.org profile of the new `RdfImporter` (section 6b); `SchemaOrgSnapshot` retired, the graph comes from EasyRdf over the fetched JSON-LD. |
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
| `rdf-vocabulary` (schema.org preset, any Turtle or JSON-LD URL or GitHub tree of `.ttl`/`.jsonld` files) | `rdf` (schema.org is an `rdf` provider with a JSON-LD document and the schema.org vocabulary rules) | search over classes or shapes, parent shown; tree when a repository folder | class IRI or `sh:NodeShape` IRI |
| `rdf-upload` (one-off: a `.ttl` or `.jsonld` pasted or uploaded in the wizard) | `rdf` | classes or shapes in the uploaded document | class or shape IRI; provenance records the file's sha256 |
| `ggm-release` (GGM preset) | `ggm` (reuses the `rdf` Turtle path for relations, cardinality and inheritance) | domain folder, diagram, class | `<tag>/<domain>/<diagram>#<Class>` |

An `rdf-vocabulary` provider's config carries `url` (or `repository`, `ref`, `path` for a tree), `format` (`turtle`, `jsonld` or `auto` by content type and extension), `shapesUrl` (optional, a SHACL file beside the vocabulary), `preferShapes` (default true), `labelLanguages` (default `["nl", "en"]`, the first language with a label wins, then any language) and `slugPrefix`.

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
- Timeouts 10 s connect, 30 s total; body cap 8 MiB (the schema.org JSON-LD is 1.5 MB, the GGM shapes file 7.4 MB); `Accept: application/schema+json, application/json, application/ld+json, text/turtle;q=0.8`. One documented exception: the GGM preset's model-wide `Gemeentelijk Gegevensmodel Linked Data.ttl` (28.9 MB) is streamed to a temporary file under a 64 MiB cap and read line by line by the hierarchy extractor (section 6); it is never held in memory as a graph. The fetcher exposes this as `getToFile()` and only the `ggm` importer calls it.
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
| `rdf_parse_failed` | 422 | Turtle or JSON-LD could not be parsed; `detail.line`, `detail.column` and `detail.message` from the parser, `detail.url` or `detail.file` |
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
- **Relations, cardinality and required from Turtle through the shared RDF path** (section 6b): the `.ttl` of the picked diagram is fetched and parsed with the RDF library into a graph; `RdfGraphMapper` reads `mim:Relatiesoort` (`rdfs:domain`, `rdfs:range`, `mim:kardinaliteit`, `rdfs:label`) and `mim:Attribuutsoort` (`mim:kardinaliteit`, `mim:lengte`) as its MIM profile. Subject local name lowercased matches a `$defs` title lowercased (`nummeraanduiding` to `Nummeraanduiding`). A relation becomes a relation property named by the relation IRI's last segment in camelCase (`ligt-in-buurt` to `ligtInBuurt`), with the `rdfs:label` as title; upper bound `*` or `n` makes it an array; a lower bound of 1 on a relation or an attribute puts the name in `required`. The range class becomes a reference in the plan (section 5), suggested `bound` when a local schema already imported that class, else `imported`. When the GGM shapes file is available (`Gemeentelijk Gegevensmodel Linked Data-shapes.ttl`, 7.4 MB, one per release), its `sh:NodeShape` for the class is preferred for cardinality, `sh:in`, `sh:pattern` and `sh:maxLength`, per the SHACL rules of section 6b; the MIM predicates are the fallback.
- **Inheritance (Ruben, 22 Dec 2026: in scope).** The per-diagram Turtle files carry no `rdfs:subClassOf` (verified on `imbag.ttl`: only `mim:Attribuutsoort`, `mim:Relatiesoort`, `mim:Enumeratiewaarde` blocks). The hierarchy lives in the model-wide `Gemeentelijk Gegevensmodel Linked Data.ttl` (28.9 MB). That file is streamed to disk by the fetcher (section 3.3) and read once per release by `GgmHierarchyExtractor`, a line reader that keeps only statements whose predicate is `rdfs:subClassOf` (the generated Turtle writes one statement per line with full or prefixed IRIs; the extractor handles both and the `@prefix` lines). The result, a map child IRI to parent IRIs, is stored in the distributed cache keyed by the file's ETag or commit (TTL rules of section 3.3; a cache miss after expiry revalidates with `If-None-Match`, a `304` keeps the index). Per imported class the extractor gives its parents; each parent becomes an entry in the reference plan (`imported` or `bound`), and the child schema gets `allOf: [<local parent slug>, ...]` after the plan is decided, so a child never carries a parent IRI the instance cannot resolve. Multi-level chains import every ancestor through the same recursion and depth cap. Properties the diagram's JSON Schema already flattened into the child are kept on the child and reported as a warning "also defined on parent <Parent>" so the user can drop the duplicate before import. `mim:Gegevensgroep` is not modelled separately; its attributes are already flattened into the class by the source.
- `ConductionNL/ggm-openregister` (v2.5.0 conversion) is not used; it is older than the source and encodes relations by hand.

## 6b. RDF as a first-class import source: Turtle, JSON-LD, SHACL

Ruben (22 Dec 2026): Turtle files are an import source in their own right, not a GGM internal. One `rdf` dialect importer (`RdfImporter`) serves the `rdf-vocabulary` kind (URL or GitHub tree of `.ttl` or `.jsonld`), the `rdf-upload` kind (a file pasted or uploaded in the wizard) and the schema.org preset, and lends its Turtle path to the `ggm` importer.

### Library decision

Verified on packagist.org, 22 Dec 2026:

| Package | Latest | Licence | PHP | Verdict |
|---|---|---|---|---|
| `sweetrdf/easyrdf` | 1.19.0, 12 Jan 2026 (1.18.2 Nov 2025, 1.18.1 Nov 2025) | BSD-3-Clause | `^8.0` | **Chosen.** Maintained fork of EasyRdf; Turtle, N-Triples, RDF/XML and JSON-LD parsers (`EasyRdf\Parser\Turtle`, `EasyRdf\Parser\JsonLd`), an in-memory graph with `resourcesMatching()`, `allResources()`, `getLiteral()` with language selection. BSD-3 is compatible with EUPL-1.2 (this app) and with AGPL-3.0-or-later. Its JSON-LD parser depends on `ml/json-ld`. |
| `ml/json-ld` | 1.2.1, 29 Sep 2022 | MIT | `>=5.3` | Pulled in by easyrdf for JSON-LD; stable, small, not on its own a reason to write a parser. Not used directly. |
| Own parser | | | | Rejected for the general case. The GGM shape is regular, a user's Turtle is not: comments, multi-line literals, blank-node property lists, collections (`sh:in ( ... )`), prefixed and relative IRIs. A hand parser would be a second Turtle implementation to maintain and to fuzz. |

Exception kept from section 6: the 28.9 MB model-wide GGM file is not loaded into an EasyRdf graph (memory of the order of ten times the file size). `GgmHierarchyExtractor` reads it line by line for `rdfs:subClassOf` only. Everything else, including the 7.4 MB shapes file, goes through EasyRdf under the 8 MiB cap. The build lane measures peak memory on the shapes file and raises the question if it exceeds 256 MB.

Parse errors: `EasyRdf\Parser\Exception` carries line and column; they are returned as `rdf_parse_failed` (422) with the message, so a user who pasted a file sees "line 42, column 7: expected '.' after object".

### Mapping, in order of preference

1. **SHACL first when shapes are present** (`preferShapes`, default true; a shape is "present" when the graph or the `shapesUrl` graph has an `sh:NodeShape` whose `sh:targetClass` is the class, or the class IRI itself is a shape). Per `sh:property`: `sh:path` gives the property IRI (name = local name camelCased, title = `sh:name` or the path's label); `sh:datatype` maps XSD to type and format (table below); `sh:class` or `sh:node` makes a relation into the reference plan; `sh:minCount >= 1` puts the name in `required`; `sh:maxCount` absent or greater than 1 makes an array, `1` a single value; `sh:in ( ... )` becomes `enum`; `sh:pattern` becomes `pattern`; `sh:maxLength` and `sh:minLength` become `maxLength` and `minLength`; `sh:description` becomes the description. `sh:or` with datatypes picks the first member and warns (no type unions, section 8).
2. **RDFS and OWL otherwise.** Classes: subjects typed `rdfs:Class` or `owl:Class`. Properties: subjects typed `rdf:Property`, `owl:DatatypeProperty` or `owl:ObjectProperty` whose `rdfs:domain` (or `schema:domainIncludes`) includes the class or one of its ancestors when "include ancestors" is on. Ranges: `rdfs:range` or `schema:rangeIncludes`; an XSD datatype maps per the table; a class range becomes a relation into the reference plan; several ranges take the most permissive datatype, or a relation when every range is a class, with a warning when mixed. No cardinality is available, so nothing is required and every property is single-valued unless `owl:FunctionalProperty` is absent and the provider sets `arraysWhenUnbounded` (default false, to keep schema.org imports as they are today).
3. **Inheritance for both paths:** `rdfs:subClassOf` parents become `allOf` entries to local schemas through the reference plan, exactly as in section 6; `owl:Thing`, `rdfs:Resource` and `schema:Thing` are stopped at unless the user ticks "include Thing".
4. **Labels and descriptions:** `rdfs:label`, `sh:name`, `skos:prefLabel`, `dcterms:title` in that order for the title; `rdfs:comment`, `sh:description`, `skos:definition`, `dcterms:description` for the description; language per `labelLanguages` (default `nl`, then `en`, then any), configurable per provider and overridable in the wizard.
5. **Markers:** `configuration['x-rdf-class']` holds the class IRI for every RDF import; for a schema.org class `configuration['x-schema-org']` is written as well (memory `schemaorg-marker-convention`), and `configuration.jsonld` keeps the `@vocab` and term map as today.

XSD to JSON Schema: `xsd:string`, `rdf:langString` to `string`; `xsd:boolean` to `boolean`; `xsd:integer`, `xsd:int`, `xsd:long`, `xsd:nonNegativeInteger`, `xsd:positiveInteger` to `integer`; `xsd:decimal`, `xsd:float`, `xsd:double` to `number`; `xsd:date` to `string` `format: date`; `xsd:dateTime` to `format: date-time`; `xsd:time` to `format: time`; `xsd:duration` to `format: duration`; `xsd:anyURI` to `format: uri`; `xsd:gYear` and other datatypes to `string` with `x-source-datatype`. GeoSPARQL `geo:wktLiteral` and the GGM `datatypen/gm-*` ranges map to `string` with `x-source-datatype`; a geometry type is not invented (memory: an unknown type refuses the schema).

### Browse and reference

Browse lists classes (or shapes) with label, IRI, parent and property count; search matches labels in any language and the IRI local name. The reference is the class IRI (or the shape IRI); `upstream.version` is the document's `owl:versionInfo`, `pav:version`, `dcterms:modified` or `schema:schemaVersion` when present, else the ETag or commit.

### Upload path

Step 1 of the wizard offers "Own file" beside the providers: paste Turtle or JSON-LD, or upload a `.ttl`, `.jsonld`, `.json` file (8 MiB cap, parsed server-side, nothing stored until import). `POST /api/schema-import/upload/preview` and `.../import` take the document body; the dialect detector recognises Turtle by `@prefix` or `PREFIX` lines and JSON-LD by `@context`. Provenance: `provider: "upload"`, `upstream.sha256`, `upstream.fileName`, no URL; "Update from source" on such a schema asks for the file again and diffs against the baseline. The upload path needs the same create right as a provider import and no admin right.

## 7. The other providers

- **DON (`json-schema-tree`, `json-schema`).** Browse: tree of `developer-overheid-nl/don-static` at `assets/schemas/**.schema.json` through the trees API (no key needed); when a DON API key is stored, search uses `schema-register/v1/schemas?q=` instead. Fetch: `fetchBase + path` with `Accept: application/schema+json`. The seven current schemas are JSON Schema 2020-12 with relative refs; `$id` rewrite per section 5. `upstream.version` = commit date and SHA of the tree. The site is beta; the preset records `config.beta: true` and the wizard shows the sentence "This provider is in beta, its URLs may change."
- **schema.org (`rdf-vocabulary`, `rdf`, preset `schemaorg`).** Document `https://schema.org/version/latest/schemaorg-current-https.jsonld` (1.5 MB, CORS *), pinned by reading `schemaVersion` from the document and storing `upstream.url` as `/version/<v>/...` so update-from-source compares releases. The document is parsed by the RDF importer of section 6b; the schema.org profile on top of the RDFS path keeps what `SchemaOrgImporter` does today (direct properties by default, ancestors opt-in, `schema:domainIncludes`/`rangeIncludes`, the schema.org datatype table, `supersededBy` skipped, Enumeration members to `enum`, class ranges to references in the plan). Marker: `configuration['x-schema-org'] = 'schema:Person'` as `SeedDirectoryVirtualSchemas` writes it, plus the existing `configuration.jsonld` block. The dialect key `schema.org` stays as an alias of `rdf` for the deprecated routes.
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
9. **Titles and slugs.** Title from the source (`title`, GGM class title, RDF label, Objecttypen `name`); slug proposed as the provider's `slugPrefix` plus kebab-case of the title. Ruben (22 Dec 2026): the prefix is **on by default for the presets** (`ggm-`, `don-`, `schemaorg-`), custom providers have a `slugPrefix` field that defaults to empty, and the proposed slug is editable in the wizard's target step. Referenced schemas imported in the same batch get the same prefix. Collision with an existing slug in the target register is shown in step 4 and blocks import until changed or "update existing" is chosen (which routes through update-from-source).

## 9. Update from source

`GET /api/schemas/{id}/source-update` (check) fetches fresh, maps, runs `ThreeWayMerge::compute()` against `importSource.baseline` and the current properties, classifies the merged result with the schema update classifier, and returns `{ upstream: {version, fetchedAt, changed: bool}, diff: {added, removed, changed, keptLocal, conflicts}, classification: safe|breaking, breaking: [...] }`. It writes only `importSource.lastCheck`. `POST /api/schemas/{id}/reimport` (apply) takes `resolvedConflicts[]` (conflicts taken from the source), `keptConflicts[]` (conflicts kept at the local value; every conflict needs one of the two, else 409 `conflicts_unresolved`, a name in either list that is no conflict answers 422 `unknown_conflict`, and a name in both lists answers 422 `conflicting_decision`), `acknowledgeBreaking`, `changeNotice`, persists through the standard update path (version bump, changelog, breaking gate, audit), refreshes `baseline`, `upstream` and `importedAt`, and keeps `include` so a property the user excluded at import stays excluded on update unless they add it. **Nightly check (Ruben, 22 Dec 2026: on by default).** `CheckSchemaSourcesJob` is a `TimedJob` (interval 24 h, `setTimeSensitivity(INSENSITIVE)`), registered on install, switched off with app config `schema_import_nightly_check = false` (admin toggle in the Schema providers section). It never applies anything. Per run:

- group imported schemas by provider and by upstream document, so a document referenced by ten schemas is fetched once;
- per group send a conditional request (`If-None-Match` with the stored ETag, or `If-Modified-Since`); a `304` writes `lastCheck.at` only and costs no body;
- for tree providers (DON, GGM) fetch the ref's commit SHA first (one request per provider); when it equals `upstream.commit` of every schema in the group, write `lastCheck.at` and stop, no further requests; otherwise fetch the tree once and only the changed paths;
- for schema.org fetch `/version/latest/` headers once per run;
- for Objecttypen fetch the versions list per objecttype (paginated, one request per objecttype);
- respect a per-provider budget per run (default 30 requests; GitHub unauthenticated is 60 per hour per IP) and stop with `lastCheck.skipped: "budget"` on the remaining schemas, picked up first the next night; a `provider_unreachable` or rate-limit answer writes `lastCheck.error` and does not retry in the same run;
- when the fresh mapping differs from `baseline`, write `lastCheck.updateAvailable: true` and `lastCheck.upstreamVersion`; the schemas list and the Source panel show the "Update available" badge, and the admin section shows per provider when the job last ran and how many schemas it marked.

A person applies the update through the dialog; there is no automatic merge, not even for a "safe" classification.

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
| `POST /api/schemas/{id}/reimport` | `NoAdminRequired` (was admin by default) | update right on the schema; `acknowledgeBreaking` as `SchemasController::update()`; per conflict `resolvedConflicts[]` (take source) or `keptConflicts[]` (keep local), 409 `conflicts_unresolved` when one is undecided, 422 `unknown_conflict` for a name that is no conflict, 422 `conflicting_decision` for a name in both lists |
| `GET /api/schema-import/{dialect}/types`, `GET .../snapshot`, `POST /api/schema-import/{dialect}` | unchanged posture, deprecated | alias onto the preset provider of that dialect (`schema.org` to `schemaorg`, `ggm` to `ggm`); `snapshot` returns `upstreamVersion`; kept for exactly one release (coordinator decision, 22 Dec 2026), removed in the one after with a changelog line |
| `POST /api/schema-import/upload/preview`, `POST /api/schema-import/upload/import` | `NoAdminRequired` | create right on the target register; body is the pasted or uploaded Turtle or JSON-LD, 8 MiB cap |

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
- **RDF library memory.** EasyRdf holds a graph in memory at roughly ten times the Turtle size; the 8 MiB cap bounds that to the order of 100 MB, the 7.4 MB GGM shapes file being the largest known input. The 28.9 MB model-wide file bypasses the graph (line reader). The build lane measures and reports peak memory in the PR body.
- **Nightly job budget.** A tenant with hundreds of imported schemas from one tree provider is served by the commit-SHA short-circuit; one that imports from many single-URL providers may need several nights to cover all schemas under the budget, which the admin section shows.

## 15. Decisions taken on the open questions (Ruben and the coordinator, 22 Dec 2026)

1. GGM inheritance is in this change: `rdfs:subClassOf` from the model-wide Turtle, streamed and indexed per release, parents as `allOf` to local schemas through the reference plan (section 6).
2. The nightly "update available" check is on by default; an administrator can switch it off (section 9).
3. The deprecated `/api/schema-import/{dialect}` aliases stay for one release (section 11).
4. Providers stay in app config (section 3.1).
5. Slug prefixes are on by default for the presets (`ggm-`, `don-`, `schemaorg-`), custom providers have an empty default, editable in the wizard (section 8).
6. Turtle and JSON-LD are first-class import sources with SHACL preferred when shapes are present, through `sweetrdf/easyrdf` (section 6b).

No open questions remain for this change.
