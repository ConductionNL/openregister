# Design: SHACL validation and generation

Status: proposed. Designed 25 Dec 2026 under one hard constraint from Ruben: OpenRegister functions without sidecars. The validator runs in PHP inside the app.

## 1. What already exists, and what this builds on

| Exists | Where | Used here for |
|---|---|---|
| RDF parsing and graphs: `sweetrdf/easyrdf` 1.20.0 (BSD-3-Clause), `EasyRdf\Graph`, `EasyRdf\Parser\Turtle`, `EasyRdf\Parser\JsonLd`, `resourcesMatching()`, `getLiteral()` with language, RDF list walking | `schema-import-external-sources` design 6b; `lib/Service/SchemaImport/Rdf/RdfDocumentParser` (positions in parse errors), `RdfShapeMapper`, `RdfShapeProperty`, `XsdDatatypeMap` on branch l5 | Parsing shapes graphs; the importer side of this change extends `RdfShapeProperty` rather than replacing it |
| JSON-LD view of an object with a derived `@context` | `json-ld-output` spec; `JsonLdSerializer`, `JsonLdContextService::buildSchemaContext()` | The data graph of the object under validation is its JSON-LD view converted to RDF |
| JSON-LD to RDF: `ml/json-ld` 1.2.1 (MIT) `JsonLD::toRdf()` | transitive dependency of easyrdf | Object to quads until `rdf-serialisation` lands `QuadsFromJsonLd` |
| Object IRI rule: `@id` is `ObjectEntity.uri`, else the absolute `objects#show` URL | `json-ld-output`, to be replaced by `rdf-serialisation` section 3 | Focus node IRI in the report |
| Class IRI of a schema: `configuration['x-rdf-class']` for an RDF import, `configuration.jsonld.type`, else the schema term on the register context | `schema-import-external-sources` 6b, `json-ld-output` | Matching `sh:targetClass`; `sh:targetClass` of generated shapes |
| JSON Schema validation: `ValidateObject::validateObject()` (Opis), `ValidationResult`, `ValidationException` with `getErrors()`, `handleValidationException()` producing `{property, keyword, message, errors}` entries, `ValidationErrorMessages` with declared messages in the request language | `lib/Service/Object/ValidateObject.php`, `lib/Service/ObjectService.php::validateObjectIfRequired()`, spec `schema-validation-messages` | SHACL runs after it; the report is mapped onto the same entry shape |
| Schema `hardValidation` flag | `Schema::$hardValidation` | Kept. SHACL has its own mode; `hardValidation === false` does not switch SHACL off (section 4.3) |
| Configuration pass-through list | `lib/Db/Schema/ConfigurationEntryRules::CONFIG_PASS_THROUGH` | `shacl` must be added here or every save drops the block in silence (memory `or-gotchas`) |
| Bulk validation: `POST /api/objects/validate` (admin, chunked by register and schema), `ObjectService::validateAndSaveTable()` writing per-object validation metadata read by the "Invalid" view | `ObjectsController::validate()` | The SHACL bulk run reuses the chunking and the metadata |
| Bulk-action job model with preview, progress, cancel, retry | spec `bulk-action-jobs` (REQ-BAJ-001..003) | The schema-wide SHACL run is one such job |
| Safe fetching of a URL with redirect checks, byte cap, ETag | `SchemaDocumentFetcher`, `SafeFetchUrl` | Fetching a shapes file from a provider or URL |
| Shapes in the GGM release: `v3.0.0/linked data/Gemeentelijk Gegevensmodel Linked Data-shapes.ttl` (7.36 MB) with `sh:targetClass` per class | GGM repository, verified 25 Dec 2026 | The named GGM scenario |
| In-process SPARQL: `SparqlQueryServiceInterface::ask()/select()`, `SparqlDataset::withOverlay()`, pre-bound `$this`, `$PATH`, `$value`, `SparqlPrefixes::fromShacl()`, `SparqlPath::fromShacl()` | sibling change `sparql-endpoint`, design section 8 | SHACL-SPARQL (section 9) |

## 2. Engine: the comparison and the decision

### 2.1 PHP libraries, verified on packagist.org and GitHub (25 Dec 2026)

| Candidate | Latest | Licence | PHP | Maintenance | Verdict |
|---|---|---|---|---|---|
| `youri/parser-shacl` | v0.2.0, 23 Feb 2026 | Apache-2.0 | `^8.2` | one author, 184 installs, requires `youri/parser-rdf: dev-main` which requires four more `dev-main` packages | A **parser** that extracts shape data; it validates nothing. `dev-main` requirements cannot be locked to a release. Rejected |
| `rdmpage/php-shacl` (GitHub only) | pushed 15 Nov 2026 | MIT | | 0 stars, not on Packagist, no releases | A personal experiment. Rejected |
| `semsol/arc2` | 3.1.0, 16 Aug 2024 | GPL-2.0-or-later and W3C | | 39 open issues | No SHACL; and the GPL obligation the `sparql-endpoint` design already refused. Rejected |
| `sweetrdf/easyrdf` | 1.20.0, 22 Dec 2026 | BSD-3-Clause | `^8.0` | active fork, releases monthly | Parsers, graph model, serialisers. **No validator.** Used as the graph layer |
| Packagist search `shacl` | | | | | 1 relevant hit (the parser above). Searches `rdf validation`, `shapes constraint`, `pyshacl`: none |

Conclusion: **no PHP SHACL validator exists that OpenRegister could depend on.** Whatever runs in-process is own code.

### 2.2 Sidecars, listed only to close the door

pySHACL (Python, Apache-2.0, the reference-grade implementation), TopBraid SHACL API and Apache Jena SHACL (Java, Apache-2.0) are complete and fast. Each needs a second runtime next to Nextcloud. Ruben's constraint excludes them, and `search-index` already guarantees OpenRegister runs without an external service. They are not compared further, not recommended as an accelerator, and this design leaves no seam for one: a shapes graph is small, a data graph is one object, and the work is bounded.

### 2.3 Decision

**An own SHACL Core engine in PHP over EasyRdf graphs**, `lib/Service/Shacl/`.

Why this is a bounded task and not a research project:

- SHACL Core is 31 constraint components, 4 target kinds, 3 severities, and a closed evaluation algorithm (W3C SHACL Recommendation, sections 2 to 4). Each component is one small class with one `validate(focus, values, shape): results` method. The reference-grade PHP size is in the order of 3,500 lines including the report, compared to ARC2's SPARQL parser alone at 5,000.
- The data graph is tiny: one object is about 25 triples, with the `rdf:type` of its related objects. No indexing, no planning, no joins beyond list walks.
- The W3C data-shapes test suite has about 190 Core manifests. It is the conformance oracle (test data only, W3C licence, run in CI from a fixture checkout, not shipped).
- EasyRdf already does the hard part that is easy to get wrong: Turtle and JSON-LD parsing, RDF lists, language-tagged and typed literals, prefix handling.

Why not JSON Schema only: `sh:hasValue`, `sh:class` on a relation target, `sh:equals` and `sh:lessThan` between properties, `sh:xone`, `sh:qualifiedValueShape`, `sh:closed`, `sh:uniqueLang`, `sh:languageIn` and a message per constraint with a severity have no JSON Schema equivalent that OpenRegister accepts (no type unions, format allowlist, `const` not relied on). The census of the GGM shapes file (proposal) shows these are the terms municipal data uses.

### 2.4 What is in and what is out, in-process

| In | Out |
|---|---|
| SHACL Core: all constraint components (section 5), all targets, implicit class targets, severities, `sh:deactivated`, `sh:message` with `{$value}`, `{$path}`, `{$focusNode}` substitution, `sh:name`, `sh:description`, property paths (predicate, inverse, sequence, alternative, zero-or-more, one-or-more, zero-or-one) | SHACL Advanced Features: `sh:rule`, SHACL functions, node expressions, `sh:target` with custom target types |
| `sh:ValidationReport` with `sh:conforms`, one `sh:ValidationResult` per failure, `sh:sourceShape`, `sh:sourceConstraintComponent`, `sh:resultPath`, `sh:value`, `sh:resultSeverity`, `sh:resultMessage`, `sh:focusNode` | SHACL-JS |
| `sh:sparql` constraints through `sparql-endpoint` when installed (section 9) | A SPARQL engine of its own |
| Shapes from: the schema import, an upload, a provider URL, the generator | Following `owl:imports` or `sh:shapesGraph` from inside a shapes file (a URL is fetched only when a person or a provider configuration names it) |

## 3. Data model

### 3.1 Table `oc_openregister_shacl_shapes`

One row per attached shapes slice. The slice is what matters: the full GGM shapes file is 7.36 MB and 2,336 node shapes; the slice for one class is the node shape targeting that class plus every shape reachable from it through `sh:property`, `sh:node`, `sh:and`, `sh:or`, `sh:xone`, `sh:not` and `sh:qualifiedValueShape`, typically a few kilobytes.

| Column | Type | Meaning |
|---|---|---|
| `id` | bigint pk | |
| `uuid` | string(36) unique | public id |
| `schema_id` | bigint, indexed | the schema the slice is attached to |
| `title` | string(255) | shown in the Shapes tab; defaults to the target shape's `rdfs:label` or local name |
| `format` | string(16) | `turtle` or `jsonld`, as stored |
| `body` | mediumtext | the slice, at most 2 MiB (a slice above that is refused with `shapes_too_large` and the advice to attach a smaller file) |
| `sha256` | string(64) | of the **source** document, for update detection |
| `shape_count` | int | node shapes in the slice |
| `target_iris` | json | the class IRIs the slice targets, for a quick "does this slice apply" check |
| `source` | json | provenance: `kind` (`imported`, `uploaded`, `provider`, `generated`), `url`, `provider`, `reference`, `version`, `fetchedAt`, `license` (SPDX id, name, URL), `importedBy` (user id, never a display name) |
| `created`, `updated` | datetime | |

The schema `configuration.shacl` block holds the behaviour, not the shapes:

```json
"shacl": {
  "mode": "warn",
  "neighbourDepth": 0,
  "sparqlConstraints": "report",
  "closedShape": false
}
```

- `mode`: `off` (default; nothing runs), `warn` (runs, records, never refuses), `enforce` (a `sh:Violation` refuses).
- `neighbourDepth`: `0` (default; related objects contribute only `rdf:type`), `1` (related objects' own properties are in the data graph, for `sh:node` across a relation), `2` (two hops; a cost warning is shown in the UI).
- `sparqlConstraints`: `report` (default; without the engine a `sh:sparql` constraint produces an `sh:Info` result saying it was not evaluated), `fail` (without the engine such a constraint produces a `sh:Violation`).
- `closedShape`: whether the **generated** shape carries `sh:closed true` with `sh:ignoredProperties (rdf:type or:register or:schema or:urn or:version or:created or:updated or:name or:description)`.

`shacl` joins `CONFIG_PASS_THROUGH` in `ConfigurationEntryRules` with value rules for the four keys; an unknown key inside the block is refused on save with a 422 that names it, never dropped.

### 3.2 Reports

A report is not a table. Three places hold it:

- The 422 body on a refused write (section 6.4).
- The object's validation metadata, the same block `validateAndSaveTable()` writes today and the "Invalid" view reads, gains `shacl: {conforms, violations, warnings, infos, checkedAt, shapesSha256}` and the compact result list. Last result only; the audit trail already records the write that produced it.
- The bulk job's own summary (REQ-BAJ-003): objects checked, conforming, with violations, with warnings, per shape and per constraint component counts, so an administrator sees "1,204 of 1,210 Nummeraanduidingen conform; 6 fail `sh:pattern` on postcode".

## 4. Architecture

```
object write ─► JSON Schema (ValidateObject, unchanged) ─► SHACL (new, when mode ≠ off) ─► save
                                                            │
             ┌──────────────────────────────────────────────┘
             ▼
  ShaclValidationService::validate(object, schema, register, ShaclOptions): ShaclReport
     ├─ CompiledShapes::for(schema)        (cache: schema version + sha256 of attached slices + generator version)
     │     └─ ShapesParser (EasyRdf) ─► ShapeGraph ─► ShapeCompiler ─► CompiledShapes
     ├─ DataGraphBuilder::fromObject(object, schema, register, neighbourDepth)
     │     └─ JsonLdSerializer view ─► ml/json-ld toRdf (QuadsFromJsonLd when rdf-serialisation lands) ─► EasyRdf\Graph
     │     └─ NeighbourTypes: rdf:type of related objects (one batched read as system)
     ├─ TargetResolver: focus nodes per shape (targetClass, targetNode, targetSubjectsOf, targetObjectsOf, implicit)
     ├─ ShapeEvaluator: per focus node, per shape, per constraint component ─► ShaclResult[]
     └─ ShaclReport: conforms, results, toJsonLd(), toTurtle(), toErrorEntries(language)
```

### 4.1 Compile once, validate often

`CompiledShapes` is a plain PHP array tree: shapes by IRI, each with its targets, its compiled path, and its constraint list as `[componentClass, parameters]`. Built once per `(schema id, schema version, sha256 of attached slices, generator version)` and kept in the distributed cache (`ICacheFactory::createDistributed('openregister-shacl')`, TTL 24 h) and in a per-request static. Parsing a slice with EasyRdf is in the order of milliseconds; compiling is linear in the shape count. The cache exists so no write pays the parse.

### 4.2 The data graph

The object under validation is turned into RDF exactly as `json-ld-output` serves it for a reader with every property visible, with the `@context` inlined so no URL is fetched. Nested objects and array items that are objects become skolem IRIs `<objectIRI>#/<json-pointer>` as the `sparql-endpoint` design 3.2 decided, so blank-node bookkeeping never enters a report. Typed literals follow the context coercions (`xsd:date`, `xsd:dateTime`, `xsd:boolean`, `xsd:integer`, `xsd:decimal`, `@id` for relations); a JSON number without a coercion becomes `xsd:integer` or `xsd:double` per the JSON-LD algorithm, and the validator treats `xsd:double` and `xsd:decimal` as satisfying `sh:datatype xsd:decimal` when the schema property is `number` (a documented leniency; strict mode is an open question, section 12).

Related objects: for every relation value that resolves to a stored object, its `rdf:type` triples are added, read as system in one batched query. That is what `sh:class` on a relation needs, and nothing more. With `neighbourDepth` 1 or 2 the related objects' own graphs are added, read as system, so `sh:node` across a relation evaluates. A relation to an object that does not exist contributes nothing; `sh:class` then fails with `sh:value` the IRI, which is the right answer.

Values the writer did not supply (`notSupplied`, draft excusals) are handled before the SHACL step the same way JSON Schema sees them: the properties are absent from the graph, and `sh:minCount` on them is suppressed for the excused properties only.

### 4.3 Coexistence with JSON Schema

- **Order.** JSON Schema first, always. It is the storage contract: types, required, the property list. If it refuses, SHACL does not run; the 422 is the one of today.
- **Both, not either.** SHACL cannot make an object valid that JSON Schema refused, and cannot be switched to replace JSON Schema. It adds constraints.
- **`hardValidation`.** `Schema::$hardValidation === false` skips JSON Schema for non-drafts. SHACL has its own `mode` and runs when `mode ≠ off` regardless, so an administrator who wants only SHACL can have it. The UI shows both switches side by side (screens).
- **Drafts.** A draft write (`draft` policy) runs SHACL in `warn` even when the schema says `enforce`, so a half-filled draft can be saved; the report is recorded and shown.
- **Which wins on contradiction.** They cannot contradict on a passing object. On a failing object the 422 lists JSON Schema entries only (SHACL did not run). This is the simplest rule and is what section 12 asks Ruben to confirm.

## 5. SHACL Core coverage

One class per constraint component under `lib/Service/Shacl/Constraint/`, each registered in `ConstraintRegistry` with the component IRI and its parameter IRIs. The table is the contract the test suite checks.

| Group | Components | Notes |
|---|---|---|
| Value type | `sh:class`, `sh:datatype`, `sh:nodeKind` | `sh:class` looks for `rdf:type` in the data graph including neighbour types; `sh:datatype` compares the literal datatype IRI and checks the lexical form is valid for the XSD type (ill-formed literals fail); all six `sh:nodeKind` values |
| Cardinality | `sh:minCount`, `sh:maxCount` | counted over the value nodes of the path |
| Value range | `sh:minExclusive`, `sh:minInclusive`, `sh:maxExclusive`, `sh:maxInclusive` | numeric, date, dateTime, time and string comparison per XSD; a value that cannot be compared fails |
| String-based | `sh:minLength`, `sh:maxLength`, `sh:pattern` with `sh:flags`, `sh:languageIn`, `sh:uniqueLang` | `sh:pattern` is translated from XPath/XQuery regex to PCRE by `PatternTranslator`; a pattern PCRE cannot express is reported as `shapes_unsupported_pattern` at attach time, never at write time |
| Property pair | `sh:equals`, `sh:disjoint`, `sh:lessThan`, `sh:lessThanOrEquals` | both sides read from the same focus node |
| Logical | `sh:not`, `sh:and`, `sh:or`, `sh:xone` | members are shapes, evaluated recursively with a depth cap of 32 |
| Shape-based | `sh:node`, `sh:property`, `sh:qualifiedValueShape` with `sh:qualifiedMinCount`, `sh:qualifiedMaxCount`, `sh:qualifiedValueShapesDisjoint` | |
| Other | `sh:closed` with `sh:ignoredProperties`, `sh:hasValue`, `sh:in` | |
| Non-validating | `sh:name`, `sh:description`, `sh:order`, `sh:group`, `sh:defaultValue` | carried into the generated shape and the report, never evaluated |

Targets: `sh:targetClass` (including `rdfs:subClassOf` chains **inside the shapes graph** only, no entailment on the data), `sh:targetNode`, `sh:targetSubjectsOf`, `sh:targetObjectsOf`, and the implicit class target (a shape that is also an `rdfs:Class`). A shape without a target is reachable only through another shape.

Severity: `sh:severity` on the shape, default `sh:Violation`; `sh:deactivated true` removes the shape from evaluation but keeps it in the report's shapes listing; `sh:message` with language tags picks the request language, else `nl`, else `en`, else any; placeholders `{$value}`, `{$path}`, `{$focusNode}` are substituted as plain text (same rule as `schema-validation-messages`).

Property paths: predicate, `sh:inversePath`, `sh:alternativePath`, sequence (RDF list), `sh:zeroOrMorePath`, `sh:oneOrMorePath`, `sh:zeroOrOnePath`, evaluated over the data graph with a visited set.

## 6. API contract

### 6.1 Routes

| Route | Verb | Posture | Guard in the body |
|---|---|---|---|
| `/api/schemas/{id}/shacl` | GET | `NoAdminRequired` | read right on the schema; returns the `shacl` block and the attached shapes list without bodies |
| `/api/schemas/{id}/shacl` | PUT | `NoAdminRequired` | the update right `SchemasController::update()` applies; body: the four keys of section 3.1 |
| `/api/schemas/{id}/shacl/shapes` | POST | `NoAdminRequired` | same update right; body is Turtle or JSON-LD (`Content-Type`), or JSON `{url}` (fetched through `SchemaDocumentFetcher`), or `{provider, reference}`; 8 MiB cap on the fetched or posted document; parsed, sliced for the schema's class, stored |
| `/api/schemas/{id}/shacl/shapes/{shape}` | GET | `NoAdminRequired` | read right on the schema; the slice as Turtle or JSON-LD |
| `/api/schemas/{id}/shacl/shapes/{shape}` | DELETE | `NoAdminRequired` | update right on the schema |
| `/api/schemas/{id}/shacl/shapes/{shape}/refresh` | POST | `NoAdminRequired` | update right; refetch from `source.url`, re-slice, report `changed: true/false` by sha256 |
| `/api/schemas/{id}/shacl/validate-all` | POST | admin (framework default), as `objects#validate` today | starts the bulk job (REQ-BAJ-001); returns the job id |
| `/api/schemas/{id}/shacl/report` | GET | `NoAdminRequired` | read right on the schema; the last bulk summary |
| `/api/objects/{register}/{schema}/shacl` | POST | `NoAdminRequired` | the create right on the schema in that register (validating a body you could not create is a probe of the shapes, not of data; the body is the caller's own); nothing is written; returns the report |
| `/api/objects/{register}/{schema}/{id}/shacl` | POST | `NoAdminRequired` | read right on **that object** (fetched under RBAC first, `objects#show` rule: 404 when it is not readable); runs the validator; returns the report with property-level RBAC applied (section 8) |
| `/api/shapes/{register}/{schema}` | GET | `PublicPage`, `NoCSRFRequired`, `AnonRateLimit(120/60)` for published schemas, as `contexts#schema` | anonymous: the schema is published, else 404; signed in: read right on the schema. Serves the generated shape unioned with the attached slices, Turtle by default, JSON-LD by `Accept` or `_format` |

CORS `OPTIONS` routes for `/api/shapes/*` as for `/api/contexts/*`. The `objects#show`, `objects#index` and `contexts#schema` responses carry `Link: </api/shapes/{register}/{schema}>; rel="http://www.w3.org/ns/shacl#shapesGraph"`.

Every `NoAdminRequired` method carries its guard in the body (gate `no-admin-idor`). The exact right checks are the ones `SchemasController::update()` and `ObjectsController::show()` apply today; the build lane names the methods in its tests.

### 6.2 The report

JSON-LD (default for `/api/objects/.../shacl` and the 422 `report` member):

```json
{
  "@context": { "sh": "http://www.w3.org/ns/shacl#", "or": "https://openregister.app/ns#" },
  "@type": "sh:ValidationReport",
  "sh:conforms": false,
  "or:shapesSha256": "…",
  "or:checkedAt": "2026-12-25T10:00:00Z",
  "sh:result": [{
    "@type": "sh:ValidationResult",
    "sh:focusNode": { "@id": "https://…/api/objects/bag/nummeraanduiding/550e8400" },
    "sh:resultPath": { "@id": "https://lod.gemeentelijkgegevensmodel.nl/def/postcode" },
    "sh:value": "1234A",
    "sh:sourceShape": { "@id": "https://lod.gemeentelijkgegevensmodel.nl/shapes/Nummeraanduiding-postcode" },
    "sh:sourceConstraintComponent": { "@id": "sh:PatternConstraintComponent" },
    "sh:resultSeverity": { "@id": "sh:Violation" },
    "sh:resultMessage": { "@language": "nl", "@value": "Postcode 1234A heeft niet de vorm 1234 AB." }
  }]
}
```

Turtle by `Accept: text/turtle` or `_format=turtle`.

### 6.3 Mapping onto the error model

`ShaclReport::toErrorEntries(language)` yields one entry per result in the shape `handleValidationException()` produces today:

| Entry key | From |
|---|---|
| `property` | the schema property whose term IRI equals `sh:resultPath` (local name when the path is a predicate; the JSON pointer of the focus node is prefixed for nested nodes, `adres/postcode`); `null` for a node-level result |
| `keyword` | `sh:` plus the component local name, `sh:PatternConstraintComponent` becomes `sh:pattern` (the parameter name), so a consumer switching on `keyword` gets a stable short token |
| `message` | `sh:resultMessage` in the request language, else the generated message of `ValidationErrorMessages` style ("Postcode must match 1234 AB") |
| `severity` | `violation`, `warning`, `info` (new key; absent on JSON Schema entries) |
| `errors` | `{shape, focusNode, value, constraint}` for a client that wants the IRIs |

### 6.4 Errors

| Code | HTTP | When |
|---|---|---|
| `shacl_violation` | 422 | `enforce` and at least one `sh:Violation`; body `{message, error, errors[], report}`; `message` is the first violation's message |
| `shapes_parse_failed` | 422 | Turtle or JSON-LD could not be parsed; `detail.line`, `detail.column`, `detail.message` as `rdf_parse_failed` does |
| `shapes_too_large` | 422 | document over 8 MiB, or slice over 2 MiB |
| `shapes_no_target` | 422 | no shape in the document targets the schema's class (by `sh:targetClass`, implicit class, or `sh:targetNode` equal to the class IRI); `detail.classIri`, `detail.targetsFound[]` (first 20) so the person sees what the file does target |
| `shapes_unsupported_pattern` | 422 | a `sh:pattern` PCRE cannot express; `detail.shape`, `detail.pattern` |
| `shape_not_found` | 404 | unknown shape uuid on this schema |
| `shacl_config_invalid` | 422 | an unknown key or value in the `shacl` block; `detail.key` |
| `shacl_limits_exceeded` | 422 (write, `enforce`) or a `sh:Violation` result (`warn`, report) | the evaluation hit a cap (section 7); never a silent pass |
| `unsafe_url`, `provider_unreachable`, `document_too_large` | as `schema-import-external-sources` 3.4 | fetching a shapes URL |

Errors never echo a secret, a display name or the body of an upstream response.

## 7. Performance budget

The write budget is `object-write-sub-500ms`: p95 under 500 ms for a create. SHACL gets **40 ms at p95** of it for the reference shape set (one node shape, up to 50 property shapes, no `sh:sparql`, `neighbourDepth` 0), measured by lane L4 on the reference instance with the GGM `Nummeraanduiding` slice and a 20-property object. Expected cost by step: JSON-LD view 2 to 5 ms (it exists for the response anyway and is reused), `toRdf` 3 to 8 ms for 25 triples, neighbour types one query 1 to 3 ms, evaluation under 5 ms, report build under 2 ms. Compile is cached (section 4.1); a cold compile of a GGM slice is measured and reported, expected under 50 ms.

Caps, all fail closed (section 6.4): 2,000 value nodes per path evaluation; logical nesting depth 32; path evaluation visits 10,000 nodes; 5,000 results per report (the rest are counted, not listed); 200 ms wall clock per object in the write path (the write is refused in `enforce`, recorded as a violation in `warn`); 2 s per object on demand and in bulk.

Attach time: parsing the full 7.36 MB GGM file with EasyRdf is expected at 10 to 30 s and several hundred MB (design 6b measured about ten times the file size). Attaching runs as a `QueuedJob` when the document is over 1 MiB; the Shapes tab shows "Preparing shapes" until the slice exists. The 8 MiB cap stands. Lane L1 measures peak memory on the GGM file and raises the question if it exceeds 512 MB.

Bulk: chunked as `objects#validate` today (`limit`, `offset`), 200 objects per chunk, the compiled shapes and neighbour types shared per chunk, progress per REQ-BAJ-003.

## 8. Security

- **Rights before work.** Every route checks its right before parsing a body or reading an object. The object-level route fetches under RBAC and answers 404 for an unreadable object, as `objects#show`.
- **No leak through a report.** The on-demand report of a stored object passes through property RBAC: for a property the caller may not read (`PropertyRbacHandler::couldReadProperty`), `sh:value` is replaced by `"withheld"` and the message is the generated one without the value. Neighbour-derived results carry the neighbour's IRI and never its values. In the write path the 422 echoes the writer's own values, as JSON Schema does today.
- **Validation reads as system, answers as the caller.** Neighbour types are read as system so a rule can reference an object the writer may not read; what reaches the caller about the neighbour is its IRI and its type.
- **Uploads and fetches.** Parsed with EasyRdf under the byte cap; `owl:imports` and remote `@context` IRIs are not followed; a JSON-LD shapes document with a remote context is refused `shapes_parse_failed` with "remote context not allowed". URLs go through `SafeFetchUrl` on every hop.
- **Regex.** `sh:pattern` runs through PCRE with `pcre.backtrack_limit` and `preg_match` time bounded by the per-object cap; a pattern that fails to compile is refused at attach time.
- **SHACL-SPARQL.** Runs only through the in-process engine with its own caps (section 9); the principal is the open question 4.
- **Admin surface.** Starting a schema-wide run stays admin, as the existing validate-all is.
- **No PII in logs.** Logs carry schema id, shape uuid, counts and durations, never a value or a user display name.

## 9. SHACL-SPARQL, conditional on `sparql-endpoint`

A separate requirement (`REQ-SHV-014`) with its own lane (L9). It depends on `SparqlQueryServiceInterface` and `SparqlDataset::withOverlay()` from the `sparql-endpoint` change (design section 8, lane I). The engine is resolved through the container as an optional dependency; when absent, `sh:sparql` constraints behave per `sparqlConstraints` (section 3.1): `report` produces an `sh:Info` result "SPARQL constraint not evaluated: no SPARQL engine installed" per constraint, `fail` produces a `sh:Violation`. Nothing is skipped in silence.

With the engine: `sh:select` runs with `$this` bound to the focus node, `$PATH` substituted through `SparqlPath::fromShacl()`, `$value` per value node for `sh:sparql` on property shapes, prefixes from `sh:prefixes` through `SparqlPrefixes::fromShacl()`, over `SparqlDataset::reachableFrom(objectIri, 2)->withOverlay(objectQuads)` so the object about to be saved is what the query sees. Each solution is one result; `sh:message` on the constraint, else the message in the solution's `?message`. Caps are the engine's; a tripped cap is `shacl_limits_exceeded`. The principal is `SparqlPrincipal::system()` by default (open question 4).

## 10. Generation and round trip

`ShapeGenerator::forSchema(schema, register): EasyRdf\Graph` produces one `sh:NodeShape` with IRI `/api/shapes/{register}/{schema}#Shape`, `sh:targetClass` the schema's class IRI, `rdfs:label` and `rdfs:comment` from title and description, `sh:closed` per `closedShape`, and one `sh:property` per schema property:

| JSON Schema | SHACL |
|---|---|
| property term IRI (from the derived context) | `sh:path` |
| `title`, `description` | `sh:name`, `sh:description` |
| in `required` | `sh:minCount 1` |
| not an array | `sh:maxCount 1` |
| array `minItems`, `maxItems` | `sh:minCount`, `sh:maxCount` |
| `type` + `format`: `string` → `xsd:string`; `integer` → `xsd:integer`; `number` → `xsd:decimal`; `boolean` → `xsd:boolean`; `date` → `xsd:date`; `date-time` → `xsd:dateTime`; `time` → `xsd:time`; `duration` → `xsd:duration`; `uri` → `sh:nodeKind sh:IRI` | `sh:datatype` or `sh:nodeKind` |
| `enum` | `sh:in` (list) |
| `pattern`, `minLength`, `maxLength` | same terms (PCRE to XPath regex where the syntax differs; a pattern that cannot be translated is omitted and listed in `or:notExpressed`) |
| `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum` | `sh:minInclusive`, `sh:maxInclusive`, `sh:minExclusive`, `sh:maxExclusive` |
| relation to a local schema | `sh:nodeKind sh:IRI`, `sh:class` the target schema's class IRI |
| nested object | `sh:node` a nested `sh:NodeShape` with its own properties |
| translatable (`i18n`) property | `sh:datatype rdf:langString`, `sh:uniqueLang true` |
| `x-openregister-validation` messages (`schema-validation-messages`) | `sh:message` per language |

The served document is the generated shape **unioned** with the attached slices. Where an attached property shape and a generated one share a `sh:path`, both are served; the generator adds nothing a slice already states for that path and constraint (so no contradicting `sh:maxCount` appears twice).

Round trip: importing the served document through the RDF importer yields a schema whose properties, types, formats, required, enums and relations equal the source schema's, and whose attached slice carries exactly the constraints the generator listed in `or:notExpressed` plus the slices that were attached. REQ-SHX-004 pins it with a golden fixture.

## 11. Importer upgrade

`RdfShapeProperty` and `RdfShapeMapper` on branch l5 map a subset; this change completes them. Rule: **everything SHACL Core says is either expressed in JSON Schema or kept as an attached slice; nothing is dropped.**

| SHACL | JSON Schema (OpenRegister guard rails apply) | Kept as shape when |
|---|---|---|
| `sh:minCount ≥ 1` | `required` | |
| `sh:maxCount 1` | scalar; `sh:maxCount n > 1` → array with `maxItems n`; `sh:minCount n > 1` → array with `minItems n` | |
| `sh:datatype` | type and format per `XsdDatatypeMap`; a format outside `PropertyValidatorHandler::STRING_FORMATS` is written as `x-source-format` | always also kept, so the exact datatype is enforced |
| `sh:nodeKind sh:IRI` | `string` with `format: uri` | other node kinds |
| `sh:in` | `enum` (literals; IRIs as strings) | `sh:in` mixing literals and IRIs |
| `sh:hasValue` | `enum [value]` when the property has no other `sh:in` | always also kept |
| `sh:pattern` (+ `sh:flags`) | `pattern` when PCRE-compatible | not PCRE-compatible, or flags other than `i` |
| `sh:minLength`, `sh:maxLength` | same | |
| `sh:minInclusive`, `sh:maxInclusive`, `sh:minExclusive`, `sh:maxExclusive` | `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum` for numeric datatypes | date, time and string bounds |
| `sh:class`, `sh:node` on an IRI-valued path | a relation property through the reference plan (bind to a local schema whose class IRI matches, else import it) | `sh:node` on a literal path |
| `sh:or` of datatypes | the first member (no type unions in OpenRegister), `x-source-alternatives` listing the others | always also kept, so the alternatives are enforced |
| `sh:and`, `sh:not`, `sh:xone`, `sh:qualifiedValueShape`, `sh:closed`, `sh:equals`, `sh:disjoint`, `sh:lessThan`, `sh:lessThanOrEquals`, `sh:uniqueLang`, `sh:languageIn`, `sh:sparql`, `sh:severity` other than Violation, `sh:message`, `sh:deactivated` | nothing | always |
| `sh:name`, `sh:description` | `title`, `description` | |

The preview (`ImportSchemaWizard` step 3) lists per property the constraints that became JSON Schema and the ones kept as a shape, with the word "shape" as a tag. On import the slice is attached with `source.kind = imported` and the schema's `shacl.mode` is set to the default of open question 1 (recommended `warn`). The GGM preset attaches the slice of `Linked Data-shapes.ttl` for the chosen class automatically; the file is fetched once per release through the fetcher's file path and cached, so a second class of the same release does not fetch it again.

## 12. Open questions for Ruben

1. **Default mode after an import attaches shapes: `warn` or `enforce`?** Recommendation: `warn`. An imported GGM shape may refuse data that was valid for years; `warn` shows the report in the Invalid view and lets the administrator switch to `enforce` per schema once it is clean.
2. **Does only `sh:Violation` refuse a write in `enforce`?** Recommendation: yes. `sh:Warning` and `sh:Info` are recorded and shown, never block. This is the W3C reading and what GGM shapes assume (they carry no severities).
3. **Without the SPARQL engine, is a `sh:sparql` constraint an `sh:Info` result or a `sh:Violation`?** Recommendation: `sh:Info` by default (`sparqlConstraints: report`), switchable to `fail` per schema. Refusing every write on a GGM schema because one shape has a SPARQL rule and the engine is not installed would make the feature unusable until `sparql-endpoint` lands.
4. **Does a SPARQL constraint run as the system principal or as the writer?** Recommendation: system, as the `sparql-endpoint` design recommends in its question 12, so a rule may read a property the writer may not; the report shows the neighbour's IRI only.
5. **Default `neighbourDepth`: 0 (types only) or 1?** Recommendation: 0. It covers `sh:class` on relations, which is what GGM uses 2,786 times, at one query. `sh:node` across a relation (19 times in GGM) is opt-in per schema.
6. **Store the slice or the whole shapes file?** Recommendation: the slice, with the source sha256 and URL for refresh. Storing 7.36 MB per GGM schema in the database serves nothing; the refresh route re-slices from the source.
7. **Dereferenceable shapes: an own route `/api/shapes/{register}/{schema}` or `_as=shapes` on `/api/contexts/...`?** Recommendation: the own route, plus the `Link rel="sh:shapesGraph"` header. A shapes graph and a context are different documents with different media types; one URL per document is what consumers expect.
8. **Does the generated shape carry `sh:closed true` by default?** Recommendation: no, opt-in per schema. OpenRegister drops undeclared properties on save, so closed adds nothing for stored data, and it breaks consumers that add their own terms to a copy.
9. **Does the bulk run write the report into the object's validation metadata and the Invalid view?** Recommendation: yes, last report only. It is where administrators already look, and the audit trail keeps history.
10. **Does the GGM preset attach the shapes slice automatically at import?** Recommendation: yes, in `warn`. It is the point of importing GGM.
11. **Strict datatypes for JSON numbers?** The JSON-LD algorithm makes `1.5` an `xsd:double` and `sh:datatype xsd:decimal` would then fail. Recommendation: lenient for `number` properties (double, decimal and float satisfy each other), strict for everything else; a per-schema `strictDatatypes` switch is not added until someone asks.
12. **On a JSON Schema failure, does SHACL still run so the 422 shows both?** Recommendation: no. JSON Schema first and alone on failure keeps the write path cheap and the message list short; the on-demand route always runs SHACL for a person who wants the full picture.

## 13. Migration

- One migration creates `oc_openregister_shacl_shapes`. No existing rows change.
- `shacl` added to the pass-through list; no schema has the block, so every schema is `off` after upgrade. Nothing refuses a write that was accepted before.
- The `json-ld-output` `@id` rule is used for focus node IRIs until `rdf-serialisation` lands; the IRI is identical by that change's own decision ("stable IRIs, no migration"), so reports stay comparable.
- The deprecated `schema-import` aliases are not touched.

## 14. Risks

- **Own engine correctness.** Mitigated by the W3C Core test suite in CI (about 190 manifests; lane L10 reports the pass count and lists every skipped manifest with a reason) and by a golden round trip.
- **XPath regex to PCRE.** Character class subtraction and some Unicode categories differ. Translated where possible, refused at attach time where not; never a silent accept.
- **EasyRdf memory on the GGM file.** Attach runs as a queued job above 1 MiB; measured in L1; the 8 MiB cap stands.
- **Write latency.** 40 ms budget measured in L4; the compile cache removes the parse from the path; fail-closed caps bound the worst case.
- **Two validators, two messages.** The error model keeps one entry shape; `keyword` and the new `severity` key tell them apart; the UI groups by severity.

## 15. Test plan

- Unit: one test class per constraint component with the W3C manifests for that component; `PatternTranslatorTest`; `DataGraphBuilderTest` per JSON Schema type and format and for skolem IRIs; `TargetResolverTest`; `ShaclReportTest` for JSON-LD, Turtle and error entries; `ShapeSlicerTest` on the GGM fixture (a recorded 300 KB excerpt containing `Nummeraanduiding` and its reachable shapes); `ShapeGeneratorTest` with the round-trip golden.
- Integration: write path in each mode; draft in `enforce`; 422 body shape; neighbour types; RBAC withholding on the on-demand route; bulk job progress and summary.
- Performance: L4 measures the 40 ms budget and reports p50, p95 and the cold compile in the PR body.
- E2E: the Shapes tab (attach by upload, switch mode, see the report), the object sidebar report, the import wizard "kept as shape" rows.
