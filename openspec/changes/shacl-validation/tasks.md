# Tasks: shacl-validation

Lanes are independently buildable PRs against `main`. No lane is above 8 points. Each lane runs the diff check while building and `composer check:strict` plus `npm run lint` once before push. Every changed method carries `@spec openspec/changes/shacl-validation/tasks.md#task-<lane>.<n>`. Dependencies are stated; lanes without one run in parallel. Hard rules for every lane: the validator is an adapter on the magic engine, reads only through `ObjectServiceInterface`, owns no table; no sidecar.

Total: 72 points over 11 lanes.

## L1. Configuration block, parsing, slicing, attach (7 points)

Depends on: nothing.

- [ ] 1.1 `shacl` in `ConfigurationEntryRules::CONFIG_PASS_THROUGH` with value rules: the four scalar keys, `shapes[]` with exactly the keys of design 3.1, body parsed in its declared format on save, caps 256 KiB per slice, 1 MiB per schema, 20 slices; `shacl_config_invalid`, `shapes_parse_failed`, `shapes_too_large`; the block as one part for the shipped-baseline guard. REQ-SHV-001, REQ-SHV-002. 2 pt
- [ ] 1.2 `ShapesParser` over `RdfDocumentParser` (Turtle, JSON-LD, remote `@context` refused, 8 MiB cap) and `ShapeSlicer` (reachable shapes through `sh:property`, `sh:node`, `sh:and`, `sh:or`, `sh:xone`, `sh:not`, `sh:qualifiedValueShape`; `shapes_no_target` with the targets found). REQ-SHV-001. 2 pt
- [ ] 1.3 `ShapeAttachment::attach()` from body, URL (`SchemaDocumentFetcher`) or provider reference, appending to `configuration.shacl.shapes` through the schema update path (version bump, changelog); `off` becomes `enforce` on attach; `refresh()` by sha256; `remove()`; `QueuedJob` `ShaclAttachJob` for documents over 1 MiB with a "preparing" state. REQ-SHV-001, REQ-SHX-003. 2 pt
- [ ] 1.4 Unit tests: slicer on the recorded GGM excerpt fixture (`tests/fixtures/shacl/ggm-nummeraanduiding-excerpt.ttl`), parse positions, no-target refusal, pass-through and refusal of unknown keys, caps; sizes of the ten largest GGM class slices and peak memory of parsing the full file measured once and reported in the PR body. 1 pt

Acceptance: attaching the GGM shapes URL to a `Nummeraanduiding` schema stores one slice under 64 KiB in `configuration.shacl.shapes` and sets `enforce`; a schema save keeps the block byte for byte.

## L2. Core engine, part one: model, targets, paths, value type, cardinality, range, string (8 points)

Depends on: nothing (works on `EasyRdf\Graph` inputs).

- [ ] 2.1 `ShapeGraph`, `ShapeCompiler`, `CompiledShapes` (plain array tree), `ConstraintRegistry`, `ShaclResult`, `ShaclReport` with `conforms` and results. REQ-SHV-006. 2 pt
- [ ] 2.2 `TargetResolver`: `sh:targetClass` with in-graph `rdfs:subClassOf`, `sh:targetNode`, `sh:targetSubjectsOf`, `sh:targetObjectsOf`, implicit class target; `sh:deactivated`; `sh:severity` default. REQ-SHV-011. 1 pt
- [ ] 2.3 `PropertyPath`: predicate, inverse, sequence, alternative, zero-or-more, one-or-more, zero-or-one with a visited set and the visit cap. REQ-SHV-011, REQ-SHV-015. 1 pt
- [ ] 2.4 Constraints `Class`, `Datatype` (lexical validity per XSD type, number leniency of decision 11), `NodeKind`, `MinCount`, `MaxCount`, `MinExclusive`, `MinInclusive`, `MaxExclusive`, `MaxInclusive`, `MinLength`, `MaxLength`, `Pattern`, `LanguageIn`, `UniqueLang`. REQ-SHV-008, REQ-SHV-009. 2 pt
- [ ] 2.5 `PatternTranslator` (XPath regex to PCRE; subtraction and unsupported categories refused). REQ-SHV-009. 1 pt
- [ ] 2.6 W3C conformance harness `W3cConformanceTest` reading the data-shapes Core manifests from a fixture checkout (not shipped; CI fetches the pinned commit), with a skip list that must carry a reason per entry; manifests for this lane's components green. 1 pt

Acceptance: every W3C manifest for the components of this lane passes or is on the reasoned skip list; the PR body lists the pass count.

## L3. Core engine, part two: pair, logical, shape-based, closed, hasValue, in, messages, report serialisation (8 points)

Depends on: L2.

- [ ] 3.1 Constraints `Equals`, `Disjoint`, `LessThan`, `LessThanOrEquals`. REQ-SHV-010. 1 pt
- [ ] 3.2 Constraints `Not`, `And`, `Or`, `Xone` with the depth cap. REQ-SHV-010. 1 pt
- [ ] 3.3 Constraints `Node`, `Property`, `QualifiedValueShape` (min, max, disjoint). REQ-SHV-010. 2 pt
- [ ] 3.4 Constraints `Closed` with `sh:ignoredProperties`, `HasValue`, `In`. REQ-SHV-010. 1 pt
- [ ] 3.5 Messages: `sh:message` language pick (request, `nl`, `en`, any), placeholders as plain text, generated fallback in the style of `ValidationErrorMessages`. REQ-SHV-007. 1 pt
- [ ] 3.6 `ShaclReport::toJsonLd()`, `toTurtle()`, `toErrorEntries(language)` (property from path and pointer, `keyword` as `sh:<parameter>`, `severity`), results cap with count. REQ-SHV-006, REQ-SHV-007. 1 pt
- [ ] 3.7 W3C manifests for this lane's components, `core/node/*`, `core/misc/*` green or reasoned-skipped. 1 pt

Acceptance: the whole Core manifest set passes except the reasoned skip list.

## L4. The write-validator port on the magic engine (5 points)

Depends on: nothing. Small on purpose: it changes the engine and should land before the adapter.

- [ ] 4.1 Kernel contract `ObjectWriteValidatorInterface::validate(ObjectWriteContext): WriteValidationOutcome`; `ObjectWriteContext` (object to store, stored version, schema, register, draft flag, excused properties, principal); `WriteValidationOutcome` (entries, `refuse`, metadata block). REQ-SHV-017. 2 pt
- [ ] 4.2 `ObjectService::saveObject()` calls every registered validator after JSON Schema accepts, merges outcomes, refuses on any `refuse` with a `WriteValidationException` translated to 422 per ADR-105, writes the metadata into `ObjectEntity::$validation`; registration through the container (tagged services). REQ-SHV-017, REQ-SHV-003. 2 pt
- [ ] 4.3 Unit tests: pipeline order, merge, refuse, metadata written, a second test adapter beside a stub (REQ-SHV-017 scenario); the `WriteValidatorPipelineTest`. 1 pt

Acceptance: an instance with no adapter registered behaves exactly as before; the stub adapter scenario is green.

## L5. The SHACL adapter: data graph, neighbours through the engine, caching, modes, performance (8 points)

Depends on: L1, L3, L4.

- [ ] 5.1 `DataGraphBuilder::fromObject()`: JSON-LD view with inlined context to RDF (`ml/json-ld` now; `QuadsFromJsonLd` when `rdf-serialisation` lands), skolem IRIs, typed literals, excused properties. REQ-SHV-006, REQ-SHV-016. 2 pt
- [ ] 5.2 `NeighbourReader`: relation values grouped by schema, one `ObjectServiceInterface::runAsSystem(fn () => findAll(...))` per schema for types, bodies at depth 1 and 2, missing targets contribute nothing; a static check that `lib/Service/Shacl/` imports no mapper. REQ-SHV-016. 1 pt
- [ ] 5.3 `ShaclWriteValidator` implementing the port: compile cache (`ICacheFactory` distributed plus request static, key schema id, version, slices sha256, generator version), data graph, targets, evaluation, report; modes `off`, `warn`, `enforce`; drafts as `warn`; outcome with `refuse` only on `sh:Violation` in `enforce`; 422 body with `report`; caps fail closed. REQ-SHV-003, REQ-SHV-004, REQ-SHV-005, REQ-SHV-015. 3 pt
- [ ] 5.4 Performance measurement on the reference instance: GGM `Nummeraanduiding` slice, 20-property object, 200 writes; p50, p95 and cold compile in the PR body; budget 40 ms p95. REQ-SHV-015. 1 pt
- [ ] 5.5 Unit and integration tests for the scenarios of REQ-SHV-003, 004, 005, 015, 016 (`ObjectServiceShaclTest`, `DataGraphBuilderTest`, `NeighbourReaderTest`). 1 pt

Acceptance: the write path refuses, records or passes per mode; the measured p95 is within budget or the PR names the gap and the cause.

## L6. On-demand, bulk, the enforce switch, occ, Invalid view (7 points)

Depends on: L5.

- [ ] 6.1 `POST /api/objects/{register}/{schema}/{id}/shacl` (read right, 404 rule, property RBAC withholding) and `POST /api/objects/{register}/{schema}/shacl` (create right, writes nothing); routes, CORS, JSON-LD and Turtle negotiation. REQ-SHV-012. 2 pt
- [ ] 6.2 `ShaclBulkValidationJob` as a bulk-action job (REQ-BAJ-001, 003): chunks of 200, shared compiled shapes, progress, cancel, summary per shape and component into the schema's last-run record; `POST /api/schemas/{id}/shacl/validate-all` (admin) and `GET /api/schemas/{id}/shacl/report`. REQ-SHV-013. 2 pt
- [ ] 6.3 The enforce switch: every transition into `enforce` (attach from `off`, `PUT` mode, import, GGM preset) enqueues the bulk run after commit; `POST /api/schemas/{id}/shacl/preview-run` dry run over the first 500 objects without metadata writes. REQ-SHV-018. 1 pt
- [ ] 6.4 `occ openregister:shacl:validate` with `--schema`, `--register`, `--limit`, `--offset`, `--format`; exit 1 on violations. REQ-SHV-013. 1 pt
- [ ] 6.5 Invalid view: SHACL filter chip, severity column, "Open" landing on the form with the report. REQ-SHV-005, REQ-SHV-018. 1 pt

Acceptance: attaching shapes to a seeded register of 1,210 objects with 6 violations ends with a summary `violations: 6` and the Invalid view lists them; `preview-run` returns the same 6 without writing anything.

## L7. Generation, dereferenceable shapes, round trip (7 points)

Depends on: L1 (union with attached slices), L2 (shape model). Can start on the generator alone.

- [ ] 7.1 `ShapeGenerator::forSchema()` per the table of design 10, including nested shapes, relations, translatable properties, declared messages, `closedShape`, `or:notExpressed`. REQ-SHX-001. 3 pt
- [ ] 7.2 `ShapeUnion`: generated plus attached slices, no duplicate constraint per path. REQ-SHX-002. 1 pt
- [ ] 7.3 `ShapesController`: `GET /api/shapes/{register}/{schema}` (posture as `contexts#schema`, Turtle default, JSON-LD, `ETag`, `Vary`), CORS; `Link rel=sh:shapesGraph` header on `objects#show`, `objects#index`, `contexts#schema`; `GET /api/schemas/{id}/shacl/shapes/{shape}` download. REQ-SHX-002, REQ-SHX-003. 2 pt
- [ ] 7.4 Round-trip golden: generate from the `persoon` fixture, import through the RDF importer, compare. Lands after L8; until then the test is marked incomplete with the reason. REQ-SHX-004. 1 pt

Acceptance: the shapes URL of a published schema answers Turtle anonymously and 404 when unpublished; the golden Turtle fixture matches.

## L8. Importer upgrade: full Core mapping, kept-as-shape, GGM auto-attach in enforce (7 points)

Depends on: L1. Builds on `feature/schema-import-external-sources-l5`'s `RdfShapeProperty` and `RdfShapeMapper` once merged.

- [ ] 8.1 `RdfShapeProperty`: cardinality to arrays with `minItems` and `maxItems`, `sh:nodeKind sh:IRI`, `sh:hasValue`, numeric bounds, `sh:flags`, `x-source-alternatives`, `sh:class` and `sh:node` through the reference plan. REQ-SIE-020. 3 pt
- [ ] 8.2 `RdfShapeMapper`: every not-expressed or partly-expressed constraint recorded per property as `keptAsShape[]`; the class slice attached on import with `source.kind = imported`; mode `enforce` unless the request says `warn`. REQ-SIE-021. 2 pt
- [ ] 8.3 GGM preset: fetch the release shapes file once per release via the fetcher's file path, slice and attach per imported class in `enforce`, "Attach shapes" and mode options in the import request; preview-run count when the target schema holds objects. REQ-SIE-022. 1 pt
- [ ] 8.4 Unit tests over the GGM excerpt fixture and the `sh:xone` fixture; `testShapesFileFetchedOncePerRelease`. 1 pt

Acceptance: importing `Nummeraanduiding` from v3.0.0 yields the mapped properties, one slice in `configuration.shacl.shapes` and `mode: enforce`; the preview payload carries `keptAsShape` per property.

## L9. UI: Shapes tab, attach dialog, enforce confirm, sidebar report, wizard preview (7 points)

Depends on: L1 (API), L6 (on-demand and preview-run routes). Styling first, heavy verification once at the end.

- [ ] 9.1 `SchemaShapesTab.vue`: mode control beside the hard-validation switch with the enforce confirm, options, slices table with download, refresh, remove, empty state, generated shape preview with "Copy URL", last run summary with "Run again" for administrators, "Preparing shapes" and "Checking existing objects" states, the "Attach the GGM shapes" banner for pre-existing GGM schemas. REQ-SHV-001, REQ-SHV-002, REQ-SHV-013, REQ-SHV-018. 3 pt
- [ ] 9.2 `AttachShapes.vue` (own file under `src/modals/schema/`): upload, URL, provider tabs; mode choice; errors with line and column and the targets found. REQ-SHV-001. 1 pt
- [ ] 9.3 `ValidationReport.vue` in the object sidebar: summary, grouped list by severity, withheld values, "Check now"; 422 entries with `severity` rendered as hints when not violation. REQ-SHV-004, REQ-SHV-012. 2 pt
- [ ] 9.4 Import wizard preview: "shape" tag per kept constraint, summary line, GGM row with mode choice and the preview-run count. REQ-SIE-021, REQ-SIE-022, REQ-SHV-018. 1 pt

Acceptance: e2e `shacl-shapes-tab`, `shacl-object-sidebar`, `shacl-warn-invalid-view`, `shacl-enforce-write`, `shacl-enforce-switch`, `shacl-ggm-import` green; `en.json` and `nl.json` complete.

## L10. SHACL-SPARQL through the SPARQL engine adapter (4 points)

Depends on: L3, and the reworked `sparql-endpoint` change landing its engine adapter (query interface with pre-bound variables, overlay of the unsaved object, principal, prefixes, path renderer). Does not start before that is on `main`; adopts its names.

- [ ] 10.1 `SparqlConstraint`: optional engine resolution; absent engine per `sparqlConstraints` (`report` → `sh:Info`, `fail` → `sh:Violation`); never skipped silently. REQ-SHV-014. 1 pt
- [ ] 10.2 With the engine: `sh:select` with `$this`, `$PATH`, `$value`, prefixes, the object overlaid on the stored data restricted to its neighbourhood, system principal, one result per solution, `sh:message` or `?message`; engine caps as `shacl_limits_exceeded`. REQ-SHV-014. 2 pt
- [ ] 10.3 W3C `sparql/*` manifests in the harness; tests for both engine states. 1 pt

Acceptance: `testAbsentEngineReports` green on an instance without the engine; the `sparql/*` manifests green with it.

## L11. GGM scenario, conformance report, documentation (4 points)

Depends on: L6, L8.

- [ ] 11.1 Seeded GGM scenario: 1,210 `Nummeraanduiding` objects with six known violations; attach in enforce; bulk run; Invalid view; fix one through the form; the e2e `shacl-bulk-run.spec.ts` and `shacl-enforce-switch.spec.ts`. REQ-SHV-013, REQ-SHV-018. 2 pt
- [ ] 11.2 Conformance report page in `docs/` listing every W3C Core manifest with pass, fail or skip and the reason, generated by the harness. 1 pt
- [ ] 11.3 Documentation: shapes on a schema, modes and what enforce does to existing data, the report, the shapes URL, the importer's kept-as-shape rule, the occ command; `writing` skill applied. 1 pt

Acceptance: the docs page builds; the conformance report shows the skip list with reasons only.
