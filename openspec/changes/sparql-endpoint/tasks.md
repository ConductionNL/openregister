# Tasks: sparql-endpoint

Lanes are independently buildable PRs against `main`. No lane is above 8 points. Lanes B to E are engine extensions in `lib/Db/MagicMapper` and `lib/Service/Object`, usable by GraphQL and the REST list endpoint as well as by SPARQL; each names the SPARQL feature it unlocks. Dependencies are stated; lanes without one run in parallel. Code carries `@spec openspec/changes/sparql-endpoint/tasks.md#task-X.N`.

Total: 85 points over 13 lanes.

## Lane A: SPARQL 1.1 parser and algebra (8 points)

Depends on: nothing.

- [x] A.1 Tokeniser for the SPARQL 1.1 terminals (IRIs, prefixed names, literals with language and datatype, numerics, variables, blank node labels, comments). 2 pt
- [x] A.2 Recursive-descent parser for Query and Update producing an algebra tree (BGP, Join, LeftJoin, Union, Minus, Filter, Extend, Values, Group, Aggregate, OrderBy, Slice, Distinct, Reduced, Project, Graph, Service, Path, subquery; InsertData, DeleteData, Modify, graph management) (REQ-SPQ-002, REQ-SPU-001). 4 pt
  - [x] A.2a The Query form: SELECT, ASK, CONSTRUCT and DESCRIBE, group graph patterns translated as SPARQL 1.1 section 18.2 (BGP, Join, LeftJoin, Union, Minus, Filter, Extend, Values, Graph, Service, subquery), solution modifiers (Group, OrderBy, Project, Distinct, Reduced, Slice) and the expression grammar with aggregates (`QueryParser`).
  - [x] A.2b Property paths (sequence, alternative, inverse, negated set, `*`, `+`, `?`) as `path` nodes, and the Update form (`QueryParser::parseUpdate`): InsertData, DeleteData, Modify with WITH and USING, DELETE WHERE, LOAD, CLEAR, DROP, CREATE, ADD, MOVE, COPY.
- [x] A.3 Normalisation: filter placement, pattern count, fixed-length path expansion, feature detection for `unsupported_feature` (REQ-SPQ-004). 1 pt
- [x] A.4 W3C SPARQL 1.1 syntax test harness (positive and negative) with a committed pass list. 1 pt
  - Harness `W3cSyntaxSuiteTest` over `tests/fixtures/sparql11-syntax/`: 109 of 110 positive tests on the pass list (`syn-pp-in-collection` needs RDF collections), and all 45 negative tests refused: `ScopeRules` checks BIND, SELECT expression and GROUP BY scope after parsing; the parser refuses variables in DATA, blank nodes in deletes and blank node labels shared across update operations (#17545).

## Lane B: engine extension X1 and X2, predicate map and IRI resolver (6 points)

Unlocks: bound-predicate patterns, `rdf:type`, typed literals, language tags, skolem IRIs. Depends on: nothing (uses the `json-ld-output` `@id` rule until `rdf-serialisation` lands).

- [x] B.1 `PredicateMap::forSchema()` from `JsonLdContextService`: predicate IRI to column or JSON pointer and back, metadata allowlist, exclusions (encrypted, write-only, `x-openregister-sparql: false`), filtered per caller by `PropertyRbacHandler::couldReadProperty`, cached with the context (REQ-SEA-001, REQ-SAC-002). 3 pt
- [x] B.2 Typed term rendering from column type and JSON Schema format; `i18n` properties as `rdf:langString` (REQ-SEA-001). 1 pt
- [x] B.3 `IriResolver`: thing IRI to (register, schema, uuid) and back; skolem IRI to JSON pointer; register IRI `/api/ld/{register}` (REQ-SEA-002). 1 pt
- [ ] B.4 Unit tests per JSON Schema type and format, per RBAC case. 1 pt

## Lane C: engine extension X3, query plan with join steps (8 points)

Unlocks: joins between objects, OPTIONAL, UNION, MINUS, FILTER, BIND, VALUES, cross-register queries, projection, ordering, paging. Depends on: B.

- [x] C.1 `MagicQueryPlan` nodes (`Scan`, `Join`, `LeftJoin`, `Union`, `Minus`, `Filter`, `Extend`, `Values`, `Project`, `Sort`, `Slice`, `Distinct`) and `MagicMapper::executePlan()` compiling a plan to one SQL statement; every `Scan` carries `rbacRowPredicateSql`, the organisation boundary, `_deleted` and the caller's visible columns (REQ-SEA-003, REQ-SAC-001). 4 pt
- [ ] C.2 `searchObjects` compiles its flat query into a one-`Scan` plan and runs through the same executor; existing list tests stay green (REQ-SEA-003). 2 pt
- [x] C.3 `Join` on relation columns across registers, extending today's `_union_register_id` union (REQ-SEA-003). 1 pt
- [ ] C.4 1M-object fixture and timing harness; freeze pattern cap and timeout defaults from measurements. 1 pt

## Lane D: engine extension X4 and X5, unpivot and nested expansion (7 points)

Unlocks: `?s ?p ?o`, `SELECT DISTINCT ?p`, patterns into nested objects and arrays of objects. Depends on: C.

- [x] D.1 Verify `JSON_TABLE` availability on the minimum supported MariaDB; choose the fallback (design 10.1). 1 pt
- [ ] D.2 Unpivot `Scan` mode: `UNION ALL` over the caller's visible columns producing `(subject, predicate, object, datatype, lang)`, column cap 2,000 (REQ-SEA-004). 3 pt
- [x] D.3 Nested expansion: `JSON_TABLE`, `jsonb_array_elements`, `json_each` per dialect, skolem subjects, filters on nested fields (REQ-SEA-005). 2 pt
- [ ] D.4 Tests for both, including the cap. 1 pt

## Lane E: engine extension X6 and X7, recursion and aggregation (7 points)

Unlocks: property paths `*` and `+`, GROUP BY, HAVING, aggregates, subqueries, EXISTS. Depends on: C.

- [x] E.1 `Recursive` node over one or more relation columns compiled to `WITH RECURSIVE` per dialect with the depth cap and the truncation marker (REQ-SEA-006). 3 pt
- [ ] E.2 `Group` with arbitrary grouping expressions and the aggregates COUNT, SUM, MIN, MAX, AVG, SAMPLE, GROUP_CONCAT (`STRING_AGG` on PostgreSQL); derived tables; correlated subqueries for EXISTS (REQ-SEA-007). 3 pt
- [x] E.3 Tests per dialect. 1 pt

## Lane F: SPARQL planner, algebra to plan (8 points)

Depends on: A, B, C (D and E for their features; the planner answers `unsupported_feature` for a node whose extension has not landed).

- [x] F.1 Pattern resolution through the predicate map: type-bound schemas, predicate-bound schema unions, shared variables to joins, dataset restriction by `FROM` and route (REQ-SPQ-002, REQ-SPQ-006). 3 pt
- [ ] F.1b Unbound-predicate patterns (`?s ?p ?o`, `<iri> ?p ?o`, `?s a ?t`) through the unpivot scan, including the exact "ASK does not leak" scenario; after D.2 (REQ-SPQ-002). 1 pt
- [ ] F.2 Built-in function library per dialect (`SqlDialect` next to `RbacSqlDialect`), XSD-typed comparisons on native columns, `or:search` to `_search` (REQ-SPQ-002, REQ-SPQ-007). 2 pt
- [ ] F.3 Fixed-length paths, GRAPH binding to the register IRI, CONSTRUCT and DESCRIBE through `JsonLdSerializer` and `QuadsFromJsonLd` per matched object (rdf-serialisation design 4.3), result mapping to bindings (REQ-SPQ-002). 2 pt
- [ ] F.4 W3C SPARQL 1.1 Query evaluation tests through a generated test schema, committed pass list per dialect. 1 pt

## Lane G: protocol endpoint (7 points)

Depends on: F.

- [ ] G.1 `SparqlController`: three request forms, `default-graph-uri` and `named-graph-uri`, `/api/sparql` and `/api/sparql/{register}` (404 on invisible), OPTIONS routes, attributes, `sparql.anonymous` switch (REQ-SPQ-001, REQ-SAC-004). 2 pt
- [ ] G.2 Result writers: SPARQL JSON, XML, CSV, TSV; RDF formats through `RdfSerialiserRegistry` of `rdf-serialisation`, streamed; content negotiation, `Vary`, 406 (REQ-SPQ-003). 2 pt
- [ ] G.3 Limits: timeout per dialect plus wall clock, row and triple caps with `Prefer: return=partial`, query size, concurrency lock, error bodies with stable codes, refusal logging (REQ-SPQ-004, REQ-SPQ-005, REQ-SAC-006). 2 pt
- [ ] G.4 Newman collection `tests/integration/openregister-sparql.postman_collection.json` covering every media type and error code. 1 pt

## Lane H: SPARQL Update through ObjectService (8 points)

Depends on: A, B, F (for `WHERE` evaluation).

- [ ] H.1 Verify the CSRF posture for app-password Basic auth on supported Nextcloud versions; decide route form (design 10.1) (REQ-SPU-001). 1 pt
- [ ] H.2 Graph-to-object mapping: subject classification, predicate to property, term to JSON type, skolem and blank nodes to nested objects, JSON patch per subject (REQ-SPU-002). 3 pt
- [ ] H.3 `INSERT DATA`, `DELETE DATA`, `DELETE/INSERT WHERE` through `ObjectService::saveObject` and `deleteObject`, one transaction per request, outcome body, refusal codes of design 5.3, 500-object cap (REQ-SPU-003, REQ-SPU-004, REQ-SPU-005). 3 pt
- [ ] H.4 W3C SPARQL 1.1 Update tests that fit the mapping, refusal tests, SHACL rollback test. 1 pt

## Lane I: federated query (5 points)

Depends on: F, G.

- [ ] I.1 Allowlist setting, `service_not_allowed`, `SafeFetchUrl::assert()` at call time, outbound client without credentials (REQ-SPF-001). 2 pt
- [ ] I.2 Bound join: `VALUES` batches of 500, remote JSON results parsed, PHP join, per-call timeout and caps, `SILENT` semantics (REQ-SPF-002, REQ-SPF-003). 2 pt
- [ ] I.3 Tests against a stub endpoint, including a private-address refusal. 1 pt

## Lane J: service description, VoID and DCAT (4 points)

Depends on: G.

- [ ] J.1 Service description on `GET /api/sparql` without `query`: formats, named graphs per visible register, update service, `sd:BasicFederatedQuery` when allowlisted, `or:search` as extension function, `or:limits`, ETag (REQ-SSD-001). 2 pt
- [ ] J.2 `GET /api/sparql/void`: `void:Dataset` plus `dcat:Dataset` per register, `dcat:DataService`, partitions (REQ-SSD-002). 1 pt
- [ ] J.3 `VoidStatisticsJob` nightly through the engine's count queries as `public` and as administrator, `or:countsFor` (REQ-SSD-003). 1 pt

## Lane K: query page (6 points)

Depends on: G, H. May ship after the endpoint (decision 14).

- [ ] K.1 Page route `/sparql`, Vue page hosting `@zazuko/yasgui` 4.6.2 with the app's tokens, dark mode, dataset selector, prefix completion from the visible contexts (REQ-SQU-001, REQ-SQU-004). 3 pt
- [ ] K.2 Error display at line and column, limit notices with "Run with partial result", downloads, URL fragment state, IRI links to object pages, update confirmation with the outcome list (REQ-SQU-002, REQ-SQU-003, REQ-SQU-006). 2 pt
- [ ] K.3 Shipped `SparqlQuery` schema with owner-only RBAC, save and load; Playwright `tests/e2e/ci/sparql-page.spec.ts` and axe scan (REQ-SQU-005). 1 pt

## Lane L: engine embedding for shacl-validation (5 points)

Depends on: C, F.

- [ ] L.1 `SparqlQueryServiceInterface` (`ask`, `select`, `construct`), `SparqlBindings` as VALUES, `SparqlLimitException`, `SparqlPrincipal::system()` marked `@internal` (REQ-SEE-001, REQ-SEE-004). 2 pt
- [ ] L.2 `SparqlDataset::withCandidate()`: a `Scan` accepts an inline candidate row that replaces the stored row of one thing IRI (REQ-SEE-002). 2 pt
- [ ] L.3 `ofThings`, `ofRegister`, `reachableFrom`; `SparqlPath::fromShacl()`, `SparqlPrefixes::fromShacl()` (REQ-SEE-003, REQ-SEE-005). 1 pt

## Lane M: operations, documentation, scenarios (6 points)

Depends on: G (settings can start after C).

- [ ] M.1 Admin settings section: limits in their ranges, anonymous switch, register exclusions, SERVICE allowlist, endpoint URLs; `GET/PUT /api/settings/sparql` with `AuthorizedAdminSetting` (REQ-SPQ-005, REQ-SPF-001, REQ-SAC-004). 2 pt
- [ ] M.2 `docs/` page: endpoint, update mapping and refusals, media types, limits, the GGM example, DCAT registration, differences from a native triplestore. 2 pt
- [ ] M.3 GGM fixture register imported through `schema-import-external-sources` with seeded data, the design 9.6 query and an `INSERT DATA` round trip as Newman tests; DCAT harvester smoke test against `/api/sparql/void`. 2 pt
