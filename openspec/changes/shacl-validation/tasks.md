# Tasks: shacl-validation

Lanes are independently buildable PRs against `main`. No lane is above 8 points. Each lane runs the diff check while building and `composer check:strict` plus `npm run lint` once before push. Every changed method carries `@spec openspec/changes/shacl-validation/tasks.md#task-<lane>.<n>`. Dependencies are stated; lanes without one run in parallel.

Total: 69 points over 10 lanes.

## L1. Shape store, parsing, slicing, configuration (8 points)

Depends on: nothing.

- [ ] 1.1 Migration `oc_openregister_shacl_shapes` with the columns of design 3.1; `ShaclShape` entity and mapper. REQ-SHV-001. 1 pt
- [ ] 1.2 `ShapesParser` over `RdfDocumentParser` (Turtle, JSON-LD, remote `@context` refused, 8 MiB cap) and `ShapeSlicer` (shapes reachable from the shape targeting the class through `sh:property`, `sh:node`, `sh:and`, `sh:or`, `sh:xone`, `sh:not`, `sh:qualifiedValueShape`; `shapes_no_target` with the targets found; slice cap 2 MiB). REQ-SHV-001. 3 pt
- [ ] 1.3 `ShapeStore::attach()` from body, URL (`SchemaDocumentFetcher`) or provider reference; `QueuedJob` `ShaclAttachJob` for documents over 1 MiB with a "preparing" state; `refresh()` by sha256; `remove()`. REQ-SHV-001, REQ-SHX-003. 2 pt
- [ ] 1.4 `shacl` in `ConfigurationEntryRules::CONFIG_PASS_THROUGH` with value rules for `mode`, `neighbourDepth`, `sparqlConstraints`, `closedShape`; `shacl_config_invalid`. REQ-SHV-002. 1 pt
- [ ] 1.5 Unit tests: slicer on the recorded GGM excerpt fixture (`tests/fixtures/shacl/ggm-nummeraanduiding-excerpt.ttl`), parse error positions, no-target refusal, pass-through and refusal of unknown keys; peak memory of parsing the full GGM file measured once and reported in the PR body. 1 pt

Acceptance: attaching the GGM shapes URL to a `Nummeraanduiding` schema stores one slice under 50 shapes; `configuration.shacl` survives a save.

## L2. Core engine, part one: model, targets, paths, value type, cardinality, range, string (8 points)

Depends on: nothing (works on `EasyRdf\Graph` inputs; L1 supplies stored slices later).

- [ ] 2.1 `ShapeGraph`, `ShapeCompiler`, `CompiledShapes` (plain array tree), `ConstraintRegistry`, `ShaclResult`, `ShaclReport` with `conforms` and results. REQ-SHV-006. 2 pt
- [ ] 2.2 `TargetResolver`: `sh:targetClass` with in-graph `rdfs:subClassOf`, `sh:targetNode`, `sh:targetSubjectsOf`, `sh:targetObjectsOf`, implicit class target; `sh:deactivated`; `sh:severity` default. REQ-SHV-011. 1 pt
- [ ] 2.3 `PropertyPath`: predicate, inverse, sequence, alternative, zero-or-more, one-or-more, zero-or-one with a visited set and the visit cap. REQ-SHV-011, REQ-SHV-015. 1 pt
- [ ] 2.4 Constraints `Class`, `Datatype` (lexical validity per XSD type, number leniency of open question 11), `NodeKind`, `MinCount`, `MaxCount`, `MinExclusive`, `MinInclusive`, `MaxExclusive`, `MaxInclusive`, `MinLength`, `MaxLength`, `Pattern`, `LanguageIn`, `UniqueLang`. REQ-SHV-008, REQ-SHV-009. 2 pt
- [ ] 2.5 `PatternTranslator` (XPath regex to PCRE; subtraction and unsupported categories refused). REQ-SHV-009. 1 pt
- [ ] 2.6 W3C conformance harness `W3cConformanceTest` reading the data-shapes Core manifests from a fixture checkout (not shipped; CI fetches the pinned commit), with a skip list that must carry a reason per entry; manifests for the components of this lane green. 1 pt

Acceptance: every W3C manifest for the components of this lane passes or is on the reasoned skip list; the PR body lists the pass count.

## L3. Core engine, part two: pair, logical, shape-based, closed, hasValue, in, messages, report serialisation (8 points)

Depends on: L2.

- [ ] 3.1 Constraints `Equals`, `Disjoint`, `LessThan`, `LessThanOrEquals`. REQ-SHV-010. 1 pt
- [ ] 3.2 Constraints `Not`, `And`, `Or`, `Xone` with the depth cap. REQ-SHV-010. 1 pt
- [ ] 3.3 Constraints `Node`, `Property`, `QualifiedValueShape` (min, max, disjoint). REQ-SHV-010. 2 pt
- [ ] 3.4 Constraints `Closed` with `sh:ignoredProperties`, `HasValue`, `In`. REQ-SHV-010. 1 pt
- [ ] 3.5 Messages: `sh:message` language pick (request, `nl`, `en`, any), placeholders `{$value}`, `{$path}`, `{$focusNode}` as plain text, generated fallback in the style of `ValidationErrorMessages`. REQ-SHV-007. 1 pt
- [ ] 3.6 `ShaclReport::toJsonLd()`, `toTurtle()`, `toErrorEntries(language)` (property from path and pointer, `keyword` as `sh:<parameter>`, `severity`), results cap with count. REQ-SHV-006, REQ-SHV-007. 1 pt
- [ ] 3.7 W3C manifests for this lane's components, `core/node/*`, `core/misc/*` green or reasoned-skipped. 1 pt

Acceptance: the whole Core manifest set passes except the reasoned skip list.

## L4. Write path integration, data graph, caching, performance (8 points)

Depends on: L1, L3.

- [ ] 4.1 `DataGraphBuilder::fromObject()`: JSON-LD view with inlined context to RDF (`ml/json-ld` now; `QuadsFromJsonLd` when `rdf-serialisation` lands), skolem IRIs for nested nodes, typed literals, `notSupplied` handling. REQ-SHV-006, REQ-SHV-016. 2 pt
- [ ] 4.2 `NeighbourTypes`: one batched system read of `rdf:type` for related objects; `neighbourDepth` 1 and 2 graphs; missing targets contribute nothing. REQ-SHV-016. 1 pt
- [ ] 4.3 `ShaclValidationService::validate()` orchestrating compile cache (`ICacheFactory` distributed plus request static, key schema id, version, slices sha256, generator version), data graph, targets, evaluation, report; wall clock and result caps fail closed. REQ-SHV-015. 2 pt
- [ ] 4.4 `ObjectService::validateObjectIfRequired()` calls SHACL after JSON Schema when `mode ≠ off`; `enforce` refuses with `ShaclViolationException` (422 `shacl_violation`, body per design 6.4, translated in the controller per ADR-105); `warn` and drafts record into the validation metadata. REQ-SHV-003, REQ-SHV-004, REQ-SHV-005. 2 pt
- [ ] 4.5 Performance measurement on the reference instance: GGM `Nummeraanduiding` slice, 20-property object, 200 writes; p50, p95 and cold compile in the PR body; budget 40 ms p95. REQ-SHV-015. 1 pt

Acceptance: the scenarios of REQ-SHV-003, 004, 005 and 016 green; the measured p95 is within budget or the PR names the gap and the cause.

## L5. On-demand, bulk, occ, Invalid view (6 points)

Depends on: L4.

- [ ] 5.1 `POST /api/objects/{register}/{schema}/{id}/shacl` (read right, 404 rule, property RBAC withholding) and `POST /api/objects/{register}/{schema}/shacl` (create right, writes nothing); routes and CORS; `Accept` negotiation JSON-LD and Turtle. REQ-SHV-012. 2 pt
- [ ] 5.2 `ShaclBulkValidationJob` as a bulk-action job (REQ-BAJ-001, 003): chunks of 200, shared compiled shapes, progress, cancel, summary per shape and component; `POST /api/schemas/{id}/shacl/validate-all` (admin) and `GET /api/schemas/{id}/shacl/report`. REQ-SHV-013. 2 pt
- [ ] 5.3 `occ openregister:shacl:validate` with `--schema`, `--register`, `--limit`, `--offset`, `--format`; exit 1 on violations. REQ-SHV-013. 1 pt
- [ ] 5.4 Invalid view: SHACL filter chip and severity column reading the metadata block. REQ-SHV-005. 1 pt

Acceptance: the bulk run over a seeded register of 1,210 objects completes and the Invalid view lists the violating ones.

## L6. Generation, dereferenceable shapes, round trip (7 points)

Depends on: L1 (union with attached slices), L2 (shape model). Can start on the generator alone.

- [ ] 6.1 `ShapeGenerator::forSchema()` per the table of design 10, including nested shapes, relations, translatable properties, declared messages, `closedShape`, `or:notExpressed`. REQ-SHX-001. 3 pt
- [ ] 6.2 `ShapeUnion`: generated plus attached slices, no duplicate constraint per path. REQ-SHX-002. 1 pt
- [ ] 6.3 `ShapesController`: `GET /api/shapes/{register}/{schema}` (posture as `contexts#schema`, Turtle default, JSON-LD, `ETag`, `Vary`), CORS; `Link rel=sh:shapesGraph` header on `objects#show`, `objects#index`, `contexts#schema`; `GET /api/schemas/{id}/shacl/shapes/{shape}` download. REQ-SHX-002, REQ-SHX-003. 2 pt
- [ ] 6.4 Round-trip golden: generate from the `persoon` fixture, import through the RDF importer, compare. Lands after L7; until then the test is marked incomplete with the reason. REQ-SHX-004. 1 pt

Acceptance: the shapes URL of a published schema answers Turtle anonymously and 404 when unpublished; the golden Turtle fixture matches.

## L7. Importer upgrade: full Core mapping, kept-as-shape, GGM auto-attach (7 points)

Depends on: L1. Builds on `feature/schema-import-external-sources-l5`'s `RdfShapeProperty` and `RdfShapeMapper` once merged.

- [ ] 7.1 `RdfShapeProperty`: cardinality to arrays with `minItems` and `maxItems`, `sh:nodeKind sh:IRI`, `sh:hasValue`, numeric bounds, `sh:flags`, `x-source-alternatives`, `sh:class` and `sh:node` through the reference plan. REQ-SIE-020. 3 pt
- [ ] 7.2 `RdfShapeMapper`: every not-expressed or partly-expressed constraint recorded per property as `keptAsShape[]`; the class slice attached on import with `source.kind = imported`; `shacl.mode` set to the configured default. REQ-SIE-021. 2 pt
- [ ] 7.3 GGM preset: fetch the release shapes file once per release via the fetcher's file path, slice and attach per imported class, "Attach shapes" option in the import request. REQ-SIE-022. 1 pt
- [ ] 7.4 Unit tests over the GGM excerpt fixture and the `sh:xone` fixture; `testShapesFileFetchedOncePerRelease`. 1 pt

Acceptance: importing `Nummeraanduiding` from v3.0.0 yields the mapped properties and one attached slice; the preview payload carries `keptAsShape` per property.

## L8. UI: Shapes tab, attach dialog, sidebar report, wizard preview (7 points)

Depends on: L1 (API), L5 (on-demand route). Styling first, heavy verification once at the end.

- [ ] 8.1 `SchemaShapesTab.vue`: mode control beside the hard-validation switch, options, shapes table with download, refresh, remove, empty state, generated shape preview with "Copy URL", last bulk summary with "Run again" for administrators, "Preparing shapes" state. REQ-SHV-001, REQ-SHV-002, REQ-SHV-013. 3 pt
- [ ] 8.2 `AttachShapes.vue` (own file under `src/modals/schema/`): upload, URL, provider tabs; errors with line and column and the targets found. REQ-SHV-001. 1 pt
- [ ] 8.3 `ValidationReport.vue` in the object sidebar: summary, grouped list by severity, withheld values, "Check now"; 422 entries with `severity` rendered as hints when not violation. REQ-SHV-004, REQ-SHV-012. 2 pt
- [ ] 8.4 Import wizard preview: "shape" tag per kept constraint, summary line, GGM "Attach shapes" row. REQ-SIE-021, REQ-SIE-022. 1 pt

Acceptance: e2e `shacl-shapes-tab`, `shacl-object-sidebar`, `shacl-warn-invalid-view`, `shacl-enforce-write`, `shacl-ggm-import` green; `en.json` and `nl.json` complete.

## L9. SHACL-SPARQL through the in-process engine (5 points)

Depends on: L3, and `sparql-endpoint` lane I (`SparqlQueryServiceInterface`, `SparqlDataset::withOverlay()`, `SparqlPath::fromShacl()`, `SparqlPrefixes::fromShacl()`). Does not start before that lane is on `main`.

- [ ] 9.1 `SparqlConstraint`: optional engine resolution; absent engine per `sparqlConstraints` (`report` → `sh:Info`, `fail` → `sh:Violation`); never skipped silently. REQ-SHV-014. 1 pt
- [ ] 9.2 With the engine: `sh:select` with `$this`, `$PATH`, `$value`, prefixes, dataset `reachableFrom(iri, 2)->withOverlay(objectQuads)`, system principal (open question 4), one result per solution, `sh:message` or `?message`; engine caps as `shacl_limits_exceeded`. REQ-SHV-014. 3 pt
- [ ] 9.3 W3C `sparql/*` manifests in the harness; tests for both engine states. 1 pt

Acceptance: `testAbsentEngineReports` green on an instance without the engine; the `sparql/*` manifests green with it.

## L10. GGM scenario, conformance report, documentation (5 points)

Depends on: L5, L7.

- [ ] 10.1 Seeded GGM scenario: 1,210 `Nummeraanduiding` objects with six known violations; bulk run; Invalid view; the e2e `shacl-bulk-run.spec.ts`. REQ-SHV-013. 2 pt
- [ ] 10.2 Conformance report page in `docs/` listing every W3C Core manifest with pass, fail or skip and the reason, generated by the harness. 1 pt
- [ ] 10.3 Documentation: shapes on a schema, modes, the report, the shapes URL, the importer's kept-as-shape rule, the occ command; `writing` skill applied. 2 pt

Acceptance: the docs page builds; the conformance report shows the skip list with reasons only.
