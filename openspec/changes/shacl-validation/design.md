# Design: SHACL validation and generation

Status: proposed. Designed 25 Dec 2026 under two hard rules from Ruben: OpenRegister functions without sidecars, and **the magic engine solves every case: the validator is an adapter hooked into the engine, which does the data and RBAC handling.** The validator runs in PHP inside the app, owns no table, and reads nothing except through the engine. Ruben's answers to the first draft's twelve questions are recorded in section 12.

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
| Configuration pass-through list | `lib/Db/Schema/ConfigurationEntryRules::CONFIG_PASS_THROUGH` | `shacl` must be added here or every save drops the block in silence (memory `or-gotchas`); the block also holds the shapes slices (section 3) |
| Schema `configuration` column: `Types::JSON`, nullable | `lib/Migration/Version1Date20250622212509.php` | MySQL and MariaDB store JSON as `LONGTEXT` (4 GB, bounded in practice by `max_allowed_packet`, 64 MB default); PostgreSQL `json` is unbounded. The size question is not the column but the entity: `Schema` is loaded on every write, so the block is capped (section 3.1) |
| Write-path adapter precedent: `WriteConstraintValidatorInterface` (`validateReadOnlyConstraints`, `validateImmutableConstraints`) called by `ObjectService` around the save | `lib/Service/Object/WriteConstraintValidatorInterface.php`, `ObjectService` lines 4220 and 4250 | The SHACL adapter is the same kind of port, one step later in the same pipeline |
| System reads through the engine: `ObjectServiceInterface::runAsSystem(callable)`; CLI and job contexts are trusted system context in `MagicOrganizationHandler::isSystemContext()` | `lib/Contract/ObjectServiceInterface.php`, `lib/Db/MagicMapper/MagicOrganizationHandler.php` | Neighbour lookups run as `runAsSystem(fn () => findAll(...))`: the engine applies tenancy and RBAC in system mode; the validator never queries a table |
| Per-object validation metadata: `ObjectEntity::$validation` (array), written by `validateAndSaveTable()` | `lib/Db/ObjectEntity.php` line 315 | The last SHACL report per object lives here, no new column |
| Data quality: `x-openregister-quality` rules scored on save (`QualityScorerInterface`, `QualityScoreOnSaveListener`, `qualityScore` and `qualityStatus` metadata columns), the Data quality page (`/quality`: KPI cards, score histogram, lowest-quality objects over `quality#index` and `quality#stats`), and quality audits with kept runs and workable failures (`QualityAudit`, `QualityAuditEvaluator::RULE_TYPES = required, format, freshness`, `POST /api/quality-audits/{id}/run`, `GET /api/quality-audit-runs/{id}/failures`, CSV export) | spec `data-quality-scoring` (REQ-RCN-003, REQ-RCN-004), `lib/Service/Quality/*`, `src/views/quality/QualityIndex.vue` | SHACL plugs in as a fourth rule type `shacl`; the SHACL bulk run **is** a quality audit run; invalid objects are found and worked from the Data quality page, not from a SHACL-only view |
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

**An own SHACL Core engine in PHP over EasyRdf graphs**, `lib/Service/Shacl/`, **packaged as an adapter of the magic engine**: `ShaclWriteValidator` implements a kernel port `ObjectWriteValidatorInterface` (`lib/Kernel/Contracts/Core/`), the magic engine's write path calls every registered write validator after JSON Schema, and the adapter reads related objects only through `ObjectServiceInterface` (`runAsSystem` where section 4.2 says so). The adapter owns no table, no SQL and no RBAC logic of its own.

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

No new table (Ruben, decision 6). Everything a schema knows about SHACL lives in `configuration.shacl`, so it travels with the schema through export, import, federated config sharing and the shipped-baseline guard like every other configuration block.

### 3.1 The `configuration.shacl` block

```json
"shacl": {
  "mode": "enforce",
  "neighbourDepth": 0,
  "sparqlConstraints": "report",
  "closedShape": false,
  "shapes": [{
    "uuid": "6f1c…",
    "title": "Nummeraanduiding",
    "format": "turtle",
    "body": "@prefix sh: … (the slice)",
    "sha256": "3f9a…",
    "shapeCount": 14,
    "targetIris": ["https://lod.gemeentelijkgegevensmodel.nl/def/Nummeraanduiding"],
    "source": {
      "kind": "provider",
      "provider": "ggm",
      "reference": "v3.0.0/…#Nummeraanduiding",
      "url": "https://raw.githubusercontent.com/…/Linked%20Data-shapes.ttl",
      "version": "v3.0.0",
      "fetchedAt": "2026-12-25T10:00:00Z",
      "license": {"spdx": "EUPL-1.2", "name": "European Union Public Licence 1.2", "url": "https://…"},
      "importedBy": "uid"
    }
  }]
}
```

- `mode`: `off` (nothing runs), `warn` (runs, records, never refuses), `enforce` (a `sh:Violation` refuses). Default `off` for a schema without shapes; **`enforce` the moment an import or the GGM preset attaches shapes** (decisions 1 and 10; section 12b says what that does to existing data).
- `neighbourDepth`: `0` (default, decision 5; related objects contribute `rdf:type` only), `1`, `2` (cost warning in the UI).
- `sparqlConstraints`: `report` (default, decision 3; without the engine a `sh:sparql` constraint yields an `sh:Info` result) or `fail` (yields a `sh:Violation`).
- `closedShape`: whether the generated shape carries `sh:closed true` (default false, decision 8).
- `shapes[]`: the attached **slices**. The slice is the shapes reachable from the shape that targets the schema's class through `sh:property`, `sh:node`, `sh:and`, `sh:or`, `sh:xone`, `sh:not` and `sh:qualifiedValueShape`. `sha256` is of the **source** document, for refresh. `importedBy` is a user id, never a display name.

### 3.2 Size

The column is `Types::JSON` (MySQL and MariaDB `LONGTEXT`, PostgreSQL `json`), so the database is not the limit. The `Schema` entity is: it is loaded, hydrated and cached on every object write and every list, and `ConfigurationEntryRules` walks the block on every schema save. Caps, enforced by the value rules: one slice at most **256 KiB** of body, all slices of one schema at most **1 MiB**, at most 20 slices. Measured on the GGM excerpt: the `Nummeraanduiding` slice is 9 KB in Turtle, the largest GGM class slice found (`Zaak`, 61 property shapes) is 44 KB. A document whose slice exceeds a cap is refused with `shapes_too_large` and the advice to attach a smaller shapes file. Lane L1 re-measures the ten largest GGM classes and reports them.

### 3.3 `ConfigurationEntryRules`

`shacl` joins `CONFIG_PASS_THROUGH` with value rules: the four scalar keys with their allowed values; `shapes[]` as a list of objects with exactly the keys above, `body` validated as parseable Turtle or JSON-LD of the declared `format` on save (so a hand-edited export cannot store a broken slice), the size caps, and `source.importedBy` kept as given (the rules never rewrite it). An unknown key inside the block is refused on save with `shacl_config_invalid` naming it, never dropped. The shipped-baseline guard treats the whole `shacl` block as one part, like `authorization` (REQ-LCA-005): an app's shipped shapes and a local attachment never merge key by key.

### 3.4 Reports

A report is not a table either. Three places hold it:

- The 422 body on a refused write (section 6.4).
- `ObjectEntity::$validation`, the block `validateAndSaveTable()` writes today, gains `shacl: {conforms, violations, warnings, infos, checkedAt, shapesSha256, results[]}` with the compact result list. Last result only; the audit trail already records the write that produced it. The object sidebar reads it.
- The quality audit run (REQ-RCN-004): the SHACL bulk run is one, so its failures (object, rules failed) are kept per run, listed, exported as CSV and shown on the Data quality page.

### 3.5 Data quality: the `shacl` rule

SHACL becomes a fourth quality rule type beside `required`, `format` and `freshness`: `{"type": "shacl", "weight": 1}` in `x-openregister-quality.rules`. The scorer reads `validation.shacl` that the adapter wrote in the same save, so the object's `qualityScore` and `qualityStatus` reflect SHACL the moment it is stored, and the Data quality page's KPI cards, histogram and "Lowest-quality objects" list show the violating objects without a new screen.

**The sub-score is graded** (Ruben, 12d): `1 - violated / evaluated`, where `evaluated` is the number of shapes the validator applied to the object (every property shape reached through the targeting node shape, plus one for each node-level constraint such as `sh:closed` or a node-level `sh:xone`) and `violated` is the number of those shapes with at least one result of severity `sh:Violation`. Warnings and infos do not count (decision 2). A shape that produces several violations on one object counts once. When `evaluated` is 0 the sub-score is 1.0. The adapter writes `shapesEvaluated` and `shapesViolated` into `validation.shacl` so the scorer never re-runs SHACL. Example on the GGM `Nummeraanduiding` slice with 20 property shapes: one wrong postcode scores 0.95, six missing required fields score 0.70, so the one-field object ranks above the six-field object in "Lowest-quality objects". The sub-score enters the weight-normalised mean exactly like `required`, `format` and `freshness`, and the object's `qualityStatus` follows the schema's existing `thresholds` (`good`, `fair`, `poor`; the defaults of `data-quality-scoring` apply when the annotation declares none), so SHACL adds no band of its own. When shapes are attached to a schema whose `x-openregister-quality` has no `shacl` rule, the attach adds one with weight 1 (and creates the annotation when absent); removing the last slice removes the rule again. A schema that declares its own weight keeps it.

The schema-wide SHACL run is a quality audit named "SHACL shapes of <schema>", population the schema, rules `[{"type": "shacl"}]`, tolerance 1.0, created on the first attach and reused afterwards. Running it (from the Shapes tab, on every switch into enforce, by schedule, or through `POST /api/quality-audits/{id}/run`) evaluates every object with the same adapter, writes each object's `validation.shacl`, recomputes its quality score, and keeps the run with its failures. "Find and fix" is therefore the existing audit-run failures list and CSV, and the lowest-quality listing, both on the Data quality page.

## 4. Architecture: an adapter on the magic engine

```
magic engine write path (ObjectService::saveObject)
  ├─ JSON Schema (ValidateObject, unchanged)
  ├─ write constraint validators (read-only, immutable: unchanged)
  ├─ ► ObjectWriteValidatorInterface adapters (new port; the SHACL adapter is the first)
  │      ShaclWriteValidator::validate(ObjectWriteContext): WriteValidationOutcome
  │        ├─ CompiledShapes::for(schema)   cache: schema version + sha256 of slices + generator version
  │        ├─ DataGraphBuilder::fromObject(object, schema, register)   JSON-LD view ─► RDF (EasyRdf graph)
  │        ├─ NeighbourReader::types(relations)   ObjectServiceInterface::runAsSystem(findAll(...)): the engine does tenancy + RBAC
  │        ├─ TargetResolver ─► ShapeEvaluator (one class per constraint component) ─► ShaclReport
  │        └─ outcome: refuse (enforce + violation) | record (metadata block) | pass
  └─ save, events, audit (unchanged)
```

### 4.1 The port

`ObjectWriteValidatorInterface` (kernel contract) has one method, `validate(ObjectWriteContext $context): WriteValidationOutcome`. The context carries the object as it will be stored, the stored version when updating, the schema, the register, the draft flag, the excused properties (`notSupplied`, draft excusals) and the acting principal. The outcome carries a list of entries in the error model shape, a `refuse` flag and an optional metadata block the engine writes into `ObjectEntity::$validation`. The engine calls the adapters in registration order after JSON Schema has accepted, merges the outcomes, refuses on any `refuse`, and writes the metadata. Nothing in the engine knows SHACL; a later adapter (a DMN decision table, a consent check) uses the same port. `WriteConstraintValidatorInterface` is not folded into the port in this change; it stays where it is.

### 4.2 Compile once, validate often

`CompiledShapes` is a plain PHP array tree: shapes by IRI, each with its targets, its compiled path, and its constraint list as `[componentClass, parameters]`. Built once per `(schema id, schema version, sha256 of all slices, generator version)` and kept in the distributed cache (`ICacheFactory::createDistributed('openregister-shacl')`, TTL 24 h) and in a per-request static. Parsing a slice with EasyRdf is in the order of milliseconds; compiling is linear in the shape count. The cache exists so no write pays the parse.

### 4.2b The data graph, read through the engine

The object under validation is turned into RDF exactly as `json-ld-output` serves it for a reader with every property visible, with the `@context` inlined so no URL is fetched. Nested objects and array items that are objects become skolem IRIs `<objectIRI>#/<json-pointer>`, so blank-node bookkeeping never enters a report. Typed literals follow the context coercions (`xsd:date`, `xsd:dateTime`, `xsd:boolean`, `xsd:integer`, `xsd:decimal`, `@id` for relations); a JSON number without a coercion becomes `xsd:integer` or `xsd:double`, and the validator is lenient for `number` properties (double, decimal and float satisfy each other) and strict otherwise (decision 11).

Related objects are read **only through the engine**: `NeighbourReader` collects the relation values, groups them by target schema, and calls `ObjectServiceInterface::runAsSystem(fn () => findAll([...uuids], fields: ['@type']))` once per schema (decision 4: system principal, so a rule may reference an object the writer may not read). The engine applies tenancy and RBAC in system mode; the adapter never touches a mapper or a table. With `neighbourDepth` 0 only the types are asked for; with 1 or 2 the related objects' bodies are read the same way and converted with the same builder. A relation to an object the engine does not return contributes nothing; `sh:class` then fails with `sh:value` the IRI, which is the right answer. What reaches the caller about a neighbour is its IRI and its type, never its values (section 8).

Values the writer did not supply (`notSupplied`, draft excusals) are absent from the graph, and `sh:minCount` on exactly those properties is suppressed.

### 4.3 Coexistence with JSON Schema

- **Order.** JSON Schema first, always. It is the storage contract: types, required, the property list. If it refuses, SHACL does not run; the 422 is the one of today.
- **Both, not either.** SHACL cannot make an object valid that JSON Schema refused, and cannot be switched to replace JSON Schema. It adds constraints.
- **`hardValidation`.** `Schema::$hardValidation === false` skips JSON Schema for non-drafts. SHACL has its own `mode` and runs when `mode ≠ off` regardless, so an administrator who wants only SHACL can have it. The UI shows both switches side by side (screens).
- **Drafts.** A draft write (`draft` policy) runs SHACL in `warn` even when the schema says `enforce`, so a half-filled draft can be saved; the report is recorded and shown.
- **Which wins on contradiction.** They cannot contradict on a passing object. On a failing object the 422 lists JSON Schema entries only (SHACL did not run), as decided (decision 12).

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
| `/api/schemas/{id}/shacl` | PUT | `NoAdminRequired` | the update right `SchemasController::update()` applies; body: the four scalar keys of section 3.1 (slices change through the shapes routes); a switch into `enforce` starts the audit run of section 12b |
| `/api/schemas/{id}/shacl/shapes` | POST | `NoAdminRequired` | same update right; body is Turtle or JSON-LD (`Content-Type`), or JSON `{url}` (fetched through `SchemaDocumentFetcher`), or `{provider, reference}`; 8 MiB cap on the fetched or posted document; parsed, sliced for the schema's class, appended to `configuration.shacl.shapes` through the normal schema update path (version bump, changelog); when `mode` is `off` it becomes `enforce`, the `shacl` quality rule is added (section 3.5) and the audit run of section 12b starts |
| `/api/schemas/{id}/shacl/shapes/{shape}` | GET | `NoAdminRequired` | read right on the schema; the slice as Turtle or JSON-LD |
| `/api/schemas/{id}/shacl/shapes/{shape}` | DELETE | `NoAdminRequired` | update right on the schema; removes the slice from the block through the schema update path |
| `/api/schemas/{id}/shacl/shapes/{shape}/refresh` | POST | `NoAdminRequired` | update right; refetch from `source.url`, re-slice, report `changed: true/false` by sha256 |
| `/api/schemas/{id}/shacl/validate-all` | POST | admin (framework default), as `objects#validate` today | runs the schema's SHACL quality audit (section 3.5), creating it on first use; returns the audit and run ids; equivalent to `POST /api/quality-audits/{id}/run` |
| `/api/schemas/{id}/shacl/report` | GET | `NoAdminRequired` | read right on the schema; the last audit run (summary, link to its failures), including the run that an attach or a mode switch started |
| `/api/schemas/{id}/shacl/dry-run` | POST | admin, as validate-all | starts `ShaclDryRunJob` over every stored object against the candidate slice in the body (or the attached slices when absent); writes no metadata and no score; returns the job id (section 12b) |
| `/api/schemas/{id}/shacl/dry-run/{job}` | GET | admin | progress and result: checked, conforming, violating, counts per constraint, first 100 violating ids |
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
| `shapes_too_large` | 422 | document over 8 MiB, one slice over 256 KiB, all slices of the schema over 1 MiB, or more than 20 slices |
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

Attach time: parsing the full 7.36 MB GGM file with EasyRdf is expected at 10 to 30 s and several hundred MB (design 6b measured about ten times the file size). Attaching runs as a `QueuedJob` when the document is over 1 MiB; the Shapes tab shows "Preparing shapes" until the slice is in the block. The 8 MiB cap stands. Lane L1 measures peak memory on the GGM file and raises the question if it exceeds 512 MB.

Schema load: the slices add their bytes to every `Schema` hydration. At the 1 MiB cap that is one extra megabyte in the schema cache per schema; the GGM slices measured so far add under 50 KB. The compiled form, not the Turtle, is what the write path uses.

Bulk and dry run: the audit evaluator iterates the population in chunks of 200, the compiled shapes and neighbour types shared per chunk, progress per REQ-RCN-004 and REQ-BAJ-003. The dry run is the same iteration with writes switched off.

## 8. Security

- **Rights before work.** Every route checks its right before parsing a body or reading an object. The object-level route fetches under RBAC and answers 404 for an unreadable object, as `objects#show`.
- **No leak through a report.** The on-demand report of a stored object passes through property RBAC: for a property the caller may not read (`PropertyRbacHandler::couldReadProperty`), `sh:value` is replaced by `"withheld"` and the message is the generated one without the value. Neighbour-derived results carry the neighbour's IRI and never its values. In the write path the 422 echoes the writer's own values, as JSON Schema does today.
- **Validation reads as system through the engine, answers as the caller.** Neighbour reads go through `ObjectServiceInterface::runAsSystem()`, so the engine's tenancy and RBAC code paths run in system mode and the adapter has no code path of its own that could skip them. A rule may therefore reference an object the writer may not read; what reaches the caller about the neighbour is its IRI and its type.
- **Uploads and fetches.** Parsed with EasyRdf under the byte cap; `owl:imports` and remote `@context` IRIs are not followed; a JSON-LD shapes document with a remote context is refused `shapes_parse_failed` with "remote context not allowed". URLs go through `SafeFetchUrl` on every hop.
- **Regex.** `sh:pattern` runs through PCRE with `pcre.backtrack_limit` and `preg_match` time bounded by the per-object cap; a pattern that fails to compile is refused at attach time.
- **SHACL-SPARQL.** Runs only through the in-process engine adapter with its own caps (section 9), as the system principal (decision 4).
- **Admin surface.** Starting a schema-wide run stays admin, as the existing validate-all is.
- **No PII in logs.** Logs carry schema id, shape uuid, counts and durations, never a value or a user display name.

## 9. SHACL-SPARQL, conditional on `sparql-endpoint`

A separate requirement (`REQ-SHV-014`) with its own lane (L10). The sibling `sparql-endpoint` change (#17093) compiles SPARQL onto magic queries through an engine adapter, no quad table; its spec `sparql-engine-embedding` (REQ-SEE-001 to 005) is the contract this change consumes. SHACL needs neither SPARQL Update nor `SERVICE`.

Names, from that spec: `OCA\OpenRegister\Service\Sparql\SparqlQueryServiceInterface::ask()`, `::select()` and `::construct()`, each taking the query text, a `SparqlDataset`, a `SparqlPrincipal` and optional `SparqlBindings` (pre-bound `$this`, `$value`, `$currentShape`, `$shapesGraph` injected as `VALUES`); `SparqlDataset::withCandidate(array $object, Schema $schema, Register $register, string $thingIri)` makes the engine treat the object about to be saved as the row of that IRI for one query, replacing the stored row; `SparqlDataset::reachableFrom(string $iri, int $hops = 2)` restricts the scan to the focus node's neighbourhood; `SparqlPrincipal::system()` (`@internal`, for validation and statistics only); `SparqlPath::fromShacl(array $path)` renders `$PATH`; `SparqlPrefixes::fromShacl(array $prefixes)` renders `PREFIX` lines; a tripped cap throws `SparqlLimitException`.

The engine is resolved through the container as an optional dependency. When absent, `sh:sparql` constraints behave per `sparqlConstraints` (decision 3): `report` produces an `sh:Info` result "SPARQL constraint not evaluated: no SPARQL engine installed" per constraint, `fail` produces a `sh:Violation`. Nothing is skipped in silence.

With the engine: for each `sh:sparql` constraint the adapter builds `SparqlDataset::reachableFrom($objectIri, 2)->withCandidate($object, $schema, $register, $objectIri)`, binds `$this` to the focus node (and `$value` per value node on a property shape), substitutes `$PATH` through `SparqlPath::fromShacl()`, prepends `SparqlPrefixes::fromShacl()`, and calls `select()` as `SparqlPrincipal::system()` (decision 4). Each solution is one result; `sh:message` on the constraint, else `?message` from the solution. A `SparqlLimitException` is `shacl_limits_exceeded`, never a pass.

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

The preview (`ImportSchemaWizard` step 3) lists per property the constraints that became JSON Schema and the ones kept as a shape, with the word "shape" as a tag. On import the slice is attached with `source.kind = imported` and the schema's `shacl.mode` becomes `enforce` (decision 1), after the whole-table dry run of section 12b when the schema already holds objects. The GGM preset attaches the slice of `Linked Data-shapes.ttl` for the chosen class automatically; the file is fetched once per release through the fetcher's file path and cached, so a second class of the same release does not fetch it again.

## 12. Decisions (Ruben, 25 Dec 2026)

The twelve questions of the first draft, answered. Where the answer changed the design, the section that changed is named.

1. **Default mode when an import attaches shapes: `enforce`.** Overrides the recommended `warn`. Section 12b designs what that does to existing data.
2. **Only `sh:Violation` refuses a write in `enforce`.** `sh:Warning` and `sh:Info` are recorded and shown, never block.
3. **A `sh:sparql` constraint before the SPARQL engine lands is an `sh:Info` result**, with a per-schema `fail` switch (`sparqlConstraints`).
4. **Constraint queries and neighbour reads run as the system principal**, through the engine (`runAsSystem`).
5. **`neighbourDepth` 0 by default.**
6. **The shapes slice is stored in `configuration.shacl`**, with the source sha256 and a refresh route. No own table. Size caps in section 3.2; the pass-through and value rules in section 3.3.
7. **Own route `/api/shapes/{register}/{schema}` plus the `Link rel="sh:shapesGraph"` header.**
8. **`sh:closed` on the generated shape is opt-in, off by default.**
9. **A bulk run stores the last report per object** in `ObjectEntity::$validation`, shown in the Data quality page.
10. **The GGM preset attaches its shapes in `enforce`**, like the default.
11. **Lenient datatypes for JSON `number`, strict otherwise.**
12. **No SHACL run when JSON Schema already failed.**

New hard rule recorded with the answers: the validator is an adapter on the magic engine (section 4), reads only through the engine (section 4.2b), owns no table (section 3), and `sh:sparql` runs through the SPARQL engine adapter (section 9).

## 12b. Enforce on a schema that already holds data

`enforce` by default means an attach can refuse tomorrow what was accepted yesterday. The design makes that visible before it happens, keeps every stored object, and hands the clean-up to the Data quality page.

**Nothing stored is touched.** Switching to `enforce`, or attaching shapes that switch it, deletes or alters no object. An object that violates the new shapes stays stored, readable and listable. Only **writes** are judged.

**A dry run over the whole table, as a job, before an import attaches shapes to a schema with data** (Ruben, 12c answer 2). The wizard calls `POST /api/schemas/{id}/shacl/dry-run` with the candidate slice; a queued job (`ShaclDryRunJob`, the audit evaluator in dry-run mode) validates every stored object against the candidate shapes, writes no metadata and no score, and reports progress at `GET /api/schemas/{id}/shacl/dry-run/{job}`: objects checked, conforming, violating, counts per constraint, and the first 100 violating object ids. The wizard shows the progress and then the count. A schema without objects skips the dry run.

**The wizard always offers to continue.** Whatever the count, the preview shows three choices: **"Continue and accept invalid objects"** (default; attaches in `enforce`, the violating objects stay as they are and are found later on the Data quality page), "Attach in warn" and "Do not attach". The confirm text names the number: "1,204 of 1,210 objects conform. 6 stay invalid until someone fixes them; they are listed under Data quality."

**The audit run starts on the switch.** Every transition into `enforce` (attach from `off`, `PUT` of the mode, import, GGM preset) runs the schema's SHACL audit after commit (section 3.5). Each object gets its `validation.shacl` and its recomputed quality score; the run keeps the failures. The Shapes tab shows "Checking existing objects" with progress, then the summary with a link "Open in Data quality".

**Accepted invalid objects carry their report.** They read, list and export as before; the object sidebar shows the violations; their `qualityStatus` is `poor` through the `shacl` rule, so they sit at the top of "Lowest-quality objects" and in the audit run's failures list. No SHACL-only list view is added.

**An update to a violating object must leave it conforming** (Ruben, 12c answer 1). In `enforce`, `PUT` of an object that still violates is refused with the full report, so the person fixing it sees every violation at once. The Data quality page's row action "Open" lands on the form with the report shown. There is no grace rule for untouched violating values: the state of the data would otherwise depend on the order of edits, and the report already says what to change.

**Drafts stay possible.** A draft write is judged as `warn` (section 4.3), so a half-fixed object can be parked.

**Switching back.** `PUT mode = warn` or `off` takes effect immediately; the reports already stored stay until the next run or write replaces them, and the `shacl` quality rule stays until the last slice is removed.

## 12c. Second round of answers (Ruben, 25 Dec 2026)

1. **Updates to an already-violating object in enforce: refused unless the write leaves the object conforming.** Kept as designed (section 12b).
2. **Dry run over the whole table as a queued job, not a sample; the wizard offers "continue and accept invalid objects"; invalid objects are found and fixed through the existing Data quality page.** Applied in sections 3.5 and 12b: the sample preview became the whole-table dry-run job, the SHACL-only list view is gone, the bulk run is a quality audit run, SHACL is a quality rule type.
3. **Caps 256 KiB per slice, 1 MiB per schema, 20 slices: shipped; revisited when a real file is refused.**
4. **SHACL-SPARQL names follow the SPARQL rework on #17093**, spec `sparql-engine-embedding` (REQ-SEE-001 to 005): `SparqlQueryServiceInterface::ask/select/construct(query, SparqlDataset, SparqlPrincipal, ?SparqlBindings)`, `SparqlDataset::withCandidate(array $object, Schema, Register, string $thingIri)`, `::ofThings()`, `::ofRegister()`, `::reachableFrom($iri, $hops = 2)`, `SparqlPrincipal::system()` (`@internal`, validation and statistics only), `SparqlPath::fromShacl()`, `SparqlPrefixes::fromShacl()`, `SparqlLimitException`. Section 9 and lane L10 use these names.

## 12d. Third round of answers (Ruben, 25 Dec 2026)

1. **The `shacl` quality sub-score is graded from the start**, by the share of shapes violated, `sh:Violation` only. Formula, example and bands in section 3.5; REQ-SHV-019 and REQ-RCN-010 carry it. No lane points change: the adapter already counts shapes while evaluating, and the scorer reads two integers instead of one boolean.
2. **One SHACL audit per schema, reused.** As designed.

Nothing in this design is open.

## 13. Migration

- No migration. No table, no column. `shacl` is added to the pass-through list; no schema has the block, so every schema is `off` after upgrade and nothing refuses a write that was accepted before.
- Schemas imported from GGM **before** this change have no shapes. They are not changed on upgrade; the Shapes tab offers "Attach the GGM v3.0.0 shapes" with the whole-table dry run of section 12b, and the administrator decides.
- The `json-ld-output` `@id` rule is used for focus node IRIs until `rdf-serialisation` lands; the IRI is identical by that change's own decision ("stable IRIs, no migration"), so reports stay comparable.
- Federated config sharing and schema export carry the `shacl` block as part of `configuration`; a receiving instance with an older OpenRegister drops the unknown key on save exactly as today, which is the existing behaviour for every unknown block and is named in the release notes.

## 14. Risks

- **Own engine correctness.** Mitigated by the W3C Core test suite in CI (about 190 manifests; lane L10 reports the pass count and lists every skipped manifest with a reason) and by a golden round trip.
- **XPath regex to PCRE.** Character class subtraction and some Unicode categories differ. Translated where possible, refused at attach time where not; never a silent accept.
- **EasyRdf memory on the GGM file.** Attach runs as a queued job above 1 MiB; measured in L1; the 8 MiB cap stands.
- **Write latency.** 40 ms budget measured in L4; the compile cache removes the parse from the path; fail-closed caps bound the worst case.
- **Two validators, two messages.** The error model keeps one entry shape; `keyword` and the new `severity` key tell them apart; the UI groups by severity.
- **Enforce by default on live data.** Mitigated by the whole-table dry run in the wizard, the audit run on every switch, the Data quality page as the work list, drafts as the parking place, and `warn` one click away (section 12b).
- **Schema entity growth.** Slices ride in `configuration`; the caps of section 3.2 bound it to 1 MiB per schema and L1 measures the GGM worst case.

## 15. Test plan

- Unit: one test class per constraint component with the W3C manifests for that component; `PatternTranslatorTest`; `DataGraphBuilderTest` per JSON Schema type and format and for skolem IRIs; `TargetResolverTest`; `ShaclReportTest` for JSON-LD, Turtle and error entries; `ShapeSlicerTest` on the GGM fixture (a recorded 300 KB excerpt containing `Nummeraanduiding` and its reachable shapes); `ShapeGeneratorTest` with the round-trip golden.
- Integration: write path in each mode; draft in `enforce`; 422 body shape; neighbour types; RBAC withholding on the on-demand route; the SHACL audit run with kept failures; the `shacl` quality rule in the scorer; the dry-run job writing nothing.
- Performance: L4 measures the 40 ms budget and reports p50, p95 and the cold compile in the PR body.
- E2E: the Shapes tab (attach by upload, switch mode, see the run), the object sidebar report, the import wizard dry run with "Continue and accept invalid objects", the Data quality page listing the accepted invalid objects.
