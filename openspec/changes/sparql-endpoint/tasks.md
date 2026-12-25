# Tasks: sparql-endpoint

Lanes are independently buildable PRs against `main`. No lane is above 8 points. Dependencies are stated; lanes without a stated dependency can run in parallel. Each task cites the requirement it realises; code carries `@spec openspec/changes/sparql-endpoint/tasks.md#task-N.N`.

Total: 69 points over 11 lanes.

## Lane A: triple index storage and extraction (8 points)

Depends on: nothing (uses the `json-ld-output` `@id` rule until `rdf-serialisation` lands).

- [ ] A.1 Migration: `oc_openregister_triples` and `oc_openregister_triple_graphs` with the columns and composite indexes of design 3.1 (REQ-STI-006). 2 pt
- [ ] A.2 `TripleExtractor::fromObject()`: JSON-LD view to quads, skolem IRIs for nested nodes, typed literals and shadow columns, language-tagged literals, exclusion of encrypted, write-only and `x-openregister-sparql: false` properties, metadata allowlist (REQ-STI-001, REQ-SEE-002 extractor half). 3 pt
- [ ] A.3 `TripleIndexWriter::replaceGraph()` and `removeGraph()`, called from `SaveObject` and the delete and soft-delete paths inside the object transaction (REQ-STI-002). 2 pt
- [ ] A.4 Unit tests per JSON Schema type and format, rollback test, read-your-writes integration test. 1 pt

## Lane B: SPARQL 1.1 parser and algebra (8 points)

Depends on: nothing.

- [ ] B.1 Tokeniser for the SPARQL 1.1 terminals (IRIs, prefixed names, literals with language and datatype, numerics, variables, blank node labels, comments). 2 pt
- [ ] B.2 Recursive-descent parser for the Query grammar producing an algebra tree (BGP, Join, LeftJoin, Union, Minus, Filter, Extend, Values, Group, Aggregate, OrderBy, Slice, Distinct, Reduced, Project, Graph, Service, Path nodes, subqueries); Update forms recognised and refused with `read_only` (REQ-SPQ-002, REQ-SPQ-004). 4 pt
- [ ] B.3 Algebra normalisation: filter placement, pattern count, path expansion for fixed-length paths, `unsupported_feature` detection (REQ-SPQ-004, REQ-SPQ-005 pattern count). 1 pt
- [ ] B.4 W3C SPARQL 1.1 syntax test suite harness (positive and negative syntax tests) with a committed pass list. 1 pt

## Lane C: SQL compiler core (8 points)

Depends on: A (table), B (algebra).

- [ ] C.1 `SqlDialect` for MySQL, MariaDB, PostgreSQL and SQLite (regex, string aggregation, statement timeout, recursive CTE syntax) (REQ-SPQ-005). 1 pt
- [ ] C.2 BGP to self-joins on hashes with parameterised terms; Join, LeftJoin (OPTIONAL), Union, Minus, Filter, Extend (BIND), Values, Graph, dataset restriction by register and object IRI (REQ-SPQ-002, REQ-SPQ-006). 4 pt
- [ ] C.3 Built-in function library mapped per dialect; XSD-typed comparison on shadow columns; ORDER BY, Slice, Distinct, Reduced, Project (REQ-SPQ-002). 2 pt
- [ ] C.4 1M-triple fixture and timing harness; freeze cap defaults from measurements (design 11). 1 pt

## Lane D: aggregates, subqueries, paths (6 points)

Depends on: C.

- [ ] D.1 Group, Aggregate (COUNT, SUM, MIN, MAX, AVG, SAMPLE, GROUP_CONCAT), HAVING, subqueries as derived tables, EXISTS and NOT EXISTS as correlated subqueries (REQ-SPQ-002). 3 pt
- [ ] D.2 Property paths `*` and `+` as recursive CTEs with the depth cap and the `or:truncated` marker; negated property sets (REQ-SPQ-002). 2 pt
- [ ] D.3 W3C SPARQL 1.1 Query evaluation tests through the overlay dataset, committed pass list per dialect (REQ-SPQ-002). 1 pt

## Lane E: access control (8 points)

Depends on: C.

- [ ] E.1 `SparqlPrincipal` (`forUser`, `public`, `@internal system`) and `SparqlDataset` (`ofRegister`, `ofGraphs`, `reachableFrom`) (REQ-SAC-005, REQ-SEE-003, REQ-SEE-004). 1 pt
- [ ] E.2 Visible-graph relation from `rbacRowPredicateSql`, `callerQualifiesForAction`, the organisation boundary and `_deleted`, joined to every pattern alias before the algebra; temp-table materialisation above 8 pairs (REQ-SAC-001, REQ-SAC-003). 3 pt
- [ ] E.3 Hidden predicate set per (schema, caller) from `PropertyRbacHandler::couldReadProperty`, fail-closed for value-dependent rules (REQ-SAC-002). 2 pt
- [ ] E.4 Differential test against `GET /api/objects` per principal; property-based leak tests for COUNT, ASK, OPTIONAL, FILTER; refusal logging without query text (REQ-SAC-001, REQ-SAC-002, REQ-SAC-006). 2 pt

## Lane F: protocol endpoint (7 points)

Depends on: C, E.

- [ ] F.1 `SparqlController` with the three request forms, `default-graph-uri` and `named-graph-uri`, `/api/sparql` and `/api/sparql/{register}` (404 for an invisible register), OPTIONS routes, attributes `PublicPage`, `NoCSRFRequired`, `AnonRateLimit(30/60)`, `UserRateLimit(240/60)`, `Sheddable`; `sparql.anonymous` switch answering 401 (REQ-SPQ-001, REQ-SAC-004). 2 pt
- [ ] F.2 Result writers: SPARQL JSON, XML, CSV, TSV; RDF writers for Turtle, N-Triples, RDF/XML, JSON-LD through `sweetrdf/easyrdf`, streamed; content negotiation with `Vary: Accept` and 406 (REQ-SPQ-003). 2 pt
- [ ] F.3 Limits: timeout per dialect plus wall clock, row and triple caps with `Prefer: return=partial`, query size, concurrency lock with `Retry-After`; error bodies with stable codes (REQ-SPQ-004, REQ-SPQ-005). 2 pt
- [ ] F.4 Newman collection `tests/integration/openregister-sparql.postman_collection.json` covering every media type and error code. 1 pt

## Lane G: service description, VoID and DCAT (4 points)

Depends on: F.

- [ ] G.1 Service description on `GET /api/sparql` without `query`: formats, named graphs per visible register, `or:indexState`, `or:limits`, ETag, three serialisations (REQ-SSD-001). 2 pt
- [ ] G.2 `GET /api/sparql/void`: `void:Dataset` plus `dcat:Dataset` per register, `dcat:DataService`, partitions (REQ-SSD-002). 1 pt
- [ ] G.3 `VoidStatisticsJob` nightly, counts as `public` and as administrator, `or:countsFor` (REQ-SSD-003). 1 pt

## Lane H: query page (6 points)

Depends on: F. May ship after the endpoint (design Q14).

- [ ] H.1 Page route `/sparql`, Vue page hosting `@zazuko/yasgui` 4.6.2 with the app's tokens, dark mode, dataset selector, prefix completion from the visible contexts (REQ-SQU-001, REQ-SQU-004). 3 pt
- [ ] H.2 Error display at line and column, limit notices with "Run with partial result", downloads, URL fragment state, IRI links to object pages (REQ-SQU-002, REQ-SQU-003). 2 pt
- [ ] H.3 Shipped `SparqlQuery` schema with owner-only RBAC, save and load; Playwright `tests/e2e/ci/sparql-page.spec.ts` and axe scan (REQ-SQU-005). 1 pt

## Lane I: engine embedding for shacl-validation (5 points)

Depends on: C, E.

- [ ] I.1 `SparqlQueryServiceInterface` (`ask`, `select`, `construct`), `SparqlBindings` injected as VALUES, `SparqlLimitException` (REQ-SEE-001). 2 pt
- [ ] I.2 `SparqlDataset::withOverlay()` as a temp table or inline relation unioned into every alias, graph replacement semantics, 10,000-quad cap (REQ-SEE-002). 2 pt
- [ ] I.3 `SparqlPath::fromShacl()`, `SparqlPrefixes::fromShacl()` and their tests (REQ-SEE-005). 1 pt

## Lane J: operations (5 points)

Depends on: A.

- [ ] J.1 Bulk session batching, `_sparql_index: 'defer'`, stale marking, `TripleReindexJob` in chunks of 500 (REQ-STI-003). 2 pt
- [ ] J.2 Schema and mapping change listeners marking graphs stale and queueing the job (REQ-STI-004). 1 pt
- [ ] J.3 `occ openregister:sparql:reindex` with `--register`, `--schema`, `--only-stale`, resumable; admin settings page section: limits in their ranges, anonymous switch, register exclusions, per-register graph counts, table size, "Rebuild" button; `GET/PUT /api/settings/sparql`, `POST /api/settings/sparql/reindex` with `AuthorizedAdminSetting` (REQ-STI-005, REQ-STI-006). 2 pt

## Lane K: documentation and scenarios (4 points)

Depends on: F, G.

- [ ] K.1 `docs/` page: endpoint, media types, limits, the GGM example of design 9.6, DCAT registration how-to, differences from a native triplestore. 2 pt
- [ ] K.2 GGM fixture register (imported through `schema-import-external-sources`) with a seeded dataset and the 9.6 query as a Newman test; DCAT harvester smoke test against `/api/sparql/void`. 2 pt
