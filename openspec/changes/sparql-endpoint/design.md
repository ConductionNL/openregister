# Design: SPARQL endpoint over register data

Status: proposed. Designed 25 Dec 2026, reworked the same day on Ruben's decisions (section 10). Two hard rules from Ruben:

1. OpenRegister functions without sidecars. Everything runs in PHP on OpenRegister's own database.
2. "Our magic engine should solve all the cases": SPARQL is an **adapter** that hooks into the magic engine, and the engine does the data and RBAC handling. Where the engine cannot express a pattern, the engine is extended. Nothing routes around it, and there is no second copy of the data.

## 1. What already exists, and what this builds on

| Existing piece | Where | Reused for |
|---|---|---|
| Magic tables: one table per schema with a column per property, JSON columns for nested data, metadata columns `_id`, `_uuid`, `_register`, `_schema`, `_name`, `_description`, `_created`, `_updated`, `_version`, `_relations`, `_deleted`, `_organisation`, `_owner` | `lib/Db/MagicMapper`, `MagicMetadataColumns` | The only data store the adapter reads and writes |
| The engine's list query: filters per property, `_search`, `_order`, `_limit`, `_offset`, `_fields`, `_extend`, `_aggregations`, facets, union across (register, schema) pairs (`_union_register_id`, `_union_schema_id`), JSON array filters (`ArrayElementFilter`, `JsonArrayContainment`), cross-table scans (`MagicCrossTableScan`) | `MagicMapper::searchObjects` and helpers | The execution path of every SPARQL scan |
| Row-level RBAC and organisation boundary, applied by the engine inside its query (`rbacRowPredicateSql`, `callerQualifiesForAction`, `publicReadLiftsOrganisationFilter`, `$now`) | `MagicRbacHandler`, `MagicOrganizationHandler`; specs `rbac-scopes`, `rbac-default-deny`, `organisation-tenancy-scope` | Untouched. The adapter never writes a WHERE clause of its own for access |
| Property-level RBAC applied on read and write | `PropertyRbacHandler` | Untouched. Hidden properties never become predicates |
| The write path: `ObjectService::saveObject`, `deleteObject`, validation (JSON Schema, and SHACL through `shacl-validation`), audit, events, relations, cascade | `lib/Service/Object/*` | The only path SPARQL Update writes through |
| JSON-LD view: `@id`, `@type`, the per-schema `@context`, vocabulary mapping in `schema.configuration.jsonld` | `lib/Service/JsonLd/*`; spec `json-ld-output` | The predicate-to-property map (section 3.2) |
| Thing and document IRIs, `/api/ld/{register}` as the register graph, Turtle and RDF/XML writers | sibling change `rdf-serialisation` | Subject IRIs, graph names, result serialisation |
| `sweetrdf/easyrdf` 1.20.0 (BSD-3-Clause) | `schema-import-external-sources` 6b | Parsing the triples of an Update request and SERVICE responses, writing RDF results. It has no query engine |
| GraphQL endpoint: parse, resolve through the engine, `#[AnonRateLimit]`, `#[UserRateLimit]`, `#[Sheddable]`, admin console `READ_ONLY` refusal | `lib/Search/Controller/GraphQLController`, `lib/Service/GraphQL/*` | The sibling adapter. SPARQL takes the same posture |
| Outbound URL guard | `lib/Service/Security/SafeFetchUrl::assert()` | Every `SERVICE` call |
| No external search index | spec `search-index` | Still true |

## 2. Architecture: the comparison and the decision

Three families were compared. Every product and package was checked against its real source on 25 Dec 2026 (packagist `p2` metadata, GitHub repository metadata, npm registry).

### 2.1 The candidates

| | (a) SPARQL as an adapter over the magic engine, engine extended where needed | (b) Triplestore sidecar synced from events | (c) Own quad table and SQL compiler next to the engine |
|---|---|---|---|
| What runs the query | The magic engine over the existing per-register magic tables, through a query plan the adapter compiles from the SPARQL algebra | Oxigraph (Apache-2.0 or MIT, pushed 23 Dec 2026), Apache Jena Fuseki (Apache-2.0), QLever (Apache-2.0), Virtuoso Open Source (GPL-2.0), as an ExApp | A SPARQL-to-SQL compiler over `oc_openregister_triples` |
| Data copies | None | One, eventually consistent | One, written in every object transaction |
| RBAC | The engine's, once | Re-implemented in the store or post-filtered (leaks through `COUNT` and `ASK`) | The engine's predicate SQL re-joined by the adapter: a second place that must stay equal |
| Consistency | Exact, read-your-writes | Lag of seconds, unbounded on outage | Exact, but every write pays for the index |
| Footprint | None beyond the queries | 200 MB to several GB RAM, one more container | About 4 GB per million objects |
| Operational cost | None new | Highest | A reindex command and a stale-graph state |
| SPARQL coverage | Everything the engine can express after the extensions of section 3; the extensions are named and sized | Complete | Near complete |
| Ruben's rules | Satisfies both | Violates rule 1 | Violates rule 2 |

### 2.2 The PHP ecosystem, verified

No maintained, permissively licensed SPARQL 1.1 parser or engine exists for PHP.

| Package | Latest | Licence | Verdict |
|---|---|---|---|
| `semsol/arc2` | 3.1.0, 16 Aug 2024; repository pushed 21 Mar 2026, 39 open issues | GPL-2.0-or-later and W3C | SPARQL 1.0 plus COUNT; no property paths, subqueries, VALUES, MINUS or BIND; MySQL-only store. Rejected (decision 3) |
| `sweetrdf/in-memory-store-sqlite` | 2.0.0, 26 Nov 2024 | GPL-2.0 | ARC2's store on SQLite, dormant. Rejected |
| `aksw/erfurt` | 1.8.0, Oct 2016, Zend Framework 1 | GPL-2.0 | Dead. Rejected |
| `sweetrdf/easyrdf` | 1.20.0, 22 Dec 2026 | BSD-3-Clause | Parsers and serialisers, remote SPARQL client. Used for RDF I/O only |
| `sweetrdf/sparql-client` 0.6.4, `bordercloud/sparql` 2.2.0, `benestar/asparagus` 0.4.2, `byjg/sparqllib` | | MIT, CC-BY-SA-4.0, GPL-2.0+, MIT | Clients and builders, not engines |
| `pietercolpaert/hardf` | 0.6.3, 2 Nov 2026 | MIT | Fast Turtle and N-Triples parser; a candidate for `rdf-serialisation` ingest |

The parser is own code: the SPARQL 1.1 grammar has 173 productions and a recursive-descent parser is in the order of 3,000 lines. The W3C SPARQL 1.1 test suite (test data, not shipped) is the conformance oracle.

### 2.3 Decision

**Option (a).** SPARQL is an adapter: parse, build the algebra, compile the algebra to a **magic query plan**, hand the plan to the engine. The engine turns the plan into one SQL statement over the magic tables of the registers in the dataset, applying its own row predicates, organisation boundary and property visibility to every scan node. Results come back as rows the adapter turns into bindings or triples. SPARQL Update compiles to `ObjectService` writes. SERVICE calls go out through `SafeFetchUrl` against an allowlist and are joined to engine results in PHP, because remote data is not register data.

Option (b) is not shipped and not recommended. Option (c), the first draft of this design, is withdrawn: it duplicated the data and the RBAC join.

### 2.4 Feature subset and the engine extension each one needs

Honest statement: today's engine expresses "list the rows of one schema that match these filters, ordered, paged, optionally extended with related objects". SPARQL needs more. Each extension below is a lane of its own in `tasks.md`, lives in `lib/Db/MagicMapper` or `lib/Service/Object`, is usable by GraphQL and the REST list endpoint too, and keeps RBAC inside the engine.

| SPARQL feature | v1 | Engine extension needed | Lane |
|---|---|---|---|
| `?s a <Type>`, `?s <p> ?o` with a known predicate | in | **X1 predicate map**: per schema, predicate IRI to property (column or JSON pointer) and back, derived from the JSON-LD context; typed term rendering from the column type | B |
| Subject by IRI, skolem IRIs for nested nodes | in | **X2 IRI resolver**: thing IRI to (register, schema, uuid) and back; `{doc}#this/adres/0` to a JSON pointer in that row | B |
| Join between two objects (`?a ex:adres ?b . ?b ex:straat ?s`) | in | **X3 query plan**: the engine accepts a plan tree (`Scan`, `Join`, `LeftJoin`, `Union`, `Minus`, `Filter`, `Project`, `Sort`, `Slice`, `Distinct`) instead of one flat filter array, and compiles it to one SQL statement; every `Scan` carries the schema's RBAC predicate and property visibility; a `Join` on a relation column joins two scans (same or different register) | C |
| OPTIONAL, UNION, MINUS, FILTER, BIND, VALUES | in | X3 (`LeftJoin`, `Union`, `Minus`, `Filter`, computed columns, inline relation) | C |
| Cross-register queries | in | X3 `Union` over per-register scans, extending today's `_union_register_id` union (decision 9) | C |
| `?s ?p ?o`, unbound predicate, `SELECT DISTINCT ?p` | in, capped | **X4 unpivot**: a `Scan` can expose every visible property of a schema as `(subject, predicate, object)` rows through a UNION ALL over its columns; capped at 2,000 columns per query | D |
| Nested objects and arrays of objects (`?s ex:contacten ?c . ?c ex:email ?e`) | in | **X5 nested expansion**: a `Scan` can expand a JSON array column into rows (`JSON_TABLE` on MySQL 8 and MariaDB 10.6, `jsonb_array_elements` on PostgreSQL, `json_each` on SQLite); today's `ArrayElementFilter` filters but does not project | D |
| Property paths `/`, `^`, `\|`, `?`, `!` | in | X3 (fixed-length expansion into joins and unions) | F |
| Property paths `*`, `+` | in, depth 8 | **X6 recursive traversal**: a `Recursive` plan node over one or more relation columns, compiled to `WITH RECURSIVE` (MySQL 8, MariaDB 10.2, PostgreSQL 8.4, SQLite 3.8.3) with a depth cap | E |
| GROUP BY, HAVING, COUNT, SUM, MIN, MAX, AVG, SAMPLE, GROUP_CONCAT, subqueries, EXISTS, NOT EXISTS | in | **X7 aggregate and subquery nodes**: `Group` with arbitrary grouping expressions (today's `_aggregations` groups by one field), derived tables, correlated subqueries | E |
| XSD-typed comparison and ordering | in | X1 renders typed literals; comparisons compile to the native column type (integer, decimal, date, datetime, boolean) so `?bouwjaar < 1950` is a numeric compare on the column | B, F |
| Built-in functions (STR, LANG, DATATYPE, BOUND, IRI, COALESCE, IF, string, numeric, date, hash functions, REGEX, IN) | in | None in the engine; compiled per dialect in the adapter's `SqlDialect`, same place as `RbacSqlDialect`. `REGEX` is unsupported on SQLite | F |
| Language-tagged literals | in | X1 maps `i18n` properties to one `rdf:langString` per language | B |
| GRAPH, FROM, FROM NAMED | in | The graph is the register (`/api/ld/{register}`); `GRAPH ?g` binds the register IRI of the scan; `FROM` restricts the dataset | F |
| `or:search(?s, "term")` full-text | in | None new: the scan's `_search` (decision 13) | J |
| SERVICE | in, allowlisted | None in the engine; remote results are joined in PHP as a `Values`-fed bound join (section 6) | I |
| Update | in | None new: `ObjectService` writes (section 5) | H |
| Entailment, custom functions, GeoSPARQL | out | | |

What is not promised: the engine does not plan join order itself; it hands one SQL statement to the database. Unselective queries hit the limits of section 7.

## 3. The adapter

### 3.1 Flow

```
SPARQL text
  → SparqlParser (own)            → algebra
  → SparqlPlanner                 → MagicQueryPlan (X3) with Scan nodes per (register, schema)
  → MagicMapper::executePlan()    → one SQL statement, RBAC and property visibility inside
  → SparqlResultMapper            → bindings (SELECT/ASK), or matched objects rendered to quads (CONSTRUCT/DESCRIBE)
  → result writer                 → SPARQL JSON, XML, CSV, TSV; RDF through RdfSerialiserRegistry
```

CONSTRUCT and DESCRIBE do not get a triple producer of their own. As the `rdf-serialisation` design states in its section 4.3, `SparqlResultMapper` renders each matched object through `JsonLdSerializer` and `QuadsFromJsonLd`, applies the CONSTRUCT template to those quads, and writes the result with `RdfSerialiserRegistry`. A `DESCRIBE <thing>` and a Turtle `GET` of the same document are therefore isomorphic, and the predicate map of section 3.2 is the same context both read.

The planner resolves every triple pattern to candidate `(register, schema, property)` triples through the predicate map (X1). `?s a ex:Pand` fixes the schema. A pattern with a bound predicate and no type is resolved to every schema in the dataset that maps that predicate; the scans are unioned. A pattern with an unbound predicate becomes an unpivot scan (X4). Shared variables become join conditions: a variable in subject position of one pattern and object position of another is a `Join` on the relation column; two patterns on the same subject are columns of the same scan.

### 3.2 Predicate map (X1)

For each schema, `PredicateMap::forSchema(Schema)` is derived from `JsonLdContextService` exactly as the `@context` is: a property maps to its vocabulary IRI when `configuration.jsonld.properties` says so, otherwise to the register-context fragment term; `rdf:type` maps to the schema's `@type`. Metadata predicates `or:register`, `or:schema`, `or:urn`, `or:version`, `or:created`, `or:updated`, `or:name`, `or:description` map to their metadata columns (decision 11). `or:owner`, `or:groups` and `_authorization` have no predicate and never will. Encrypted, write-only and `x-openregister-sparql: false` properties have no predicate. The map is cached with the context and invalidated by the same schema events.

Types from JSON Schema: `integer` to `xsd:integer`, `number` to `xsd:decimal`, `boolean` to `xsd:boolean`, `format: date` to `xsd:date`, `format: date-time` to `xsd:dateTime`, `format: uri` to an IRI object, relation properties to the related thing IRI, everything else `xsd:string`.

### 3.3 IRI resolver (X2)

Thing IRIs follow the `rdf-serialisation` rule: the document IRI `{doc}` and the thing IRI `{doc}#this`. A nested node is the skolem IRI `{doc}#this/{property}`, for example `{doc}#this/adres` and `{doc}#this/contacten/0`; the path after `#this/` is the JSON pointer without its leading slash, so the IRI has one `#`. The resolver turns a thing IRI into `(register, schema, uuid)` and back, and a skolem IRI into that row and pointer. The adapter never parses IRIs itself. Until `rdf-serialisation` lands, the resolver uses the `json-ld-output` `@id` rule; a rule change is a resolver change only, because nothing is stored.

### 3.4 Why there is no index

Every query reads the magic tables through the engine. There is no copy, no write-path cost, no catch-up job, no stale state. Decision 1 is moot: every register is queryable by default and an administrator can exclude one, which removes it from the dataset at planning time.

## 4. Access control

The rule: **the adapter never writes an access predicate.** Every `Scan` node is executed by the engine with the same `rbacRowPredicateSql`, organisation boundary, `_deleted` filter and property visibility that `GET /api/objects/{register}/{schema}` applies. Because the join to visibility is inside each scan, it precedes OPTIONAL, MINUS, EXISTS and aggregation, and no construct can observe an invisible row or a hidden property.

- **Row level:** a scan over a schema for which `callerQualifiesForAction(schema, 'read')` is false is dropped at planning time; the rest carry the engine's predicate, `$now` and friends resolved by the engine.
- **Property level:** the predicate map handed to the planner is already filtered by `PropertyRbacHandler::couldReadProperty` for the caller, so a hidden property has no predicate for that caller: a `FILTER` on it matches nothing and `?p` enumeration never lists it. A value-dependent property rule hides the predicate for the whole schema for that caller (fail closed).
- **Relations:** a relation to an invisible object yields the IRI as a value, as the JSON does; joining into it yields nothing.
- **Principals:** authenticated user from `IUserSession`; anonymous as the `public` pseudo-group without organisation, switchable off (decision 6); `SparqlPrincipal::system()` for `shacl-validation` and the statistics job, constructible from PHP only.
- **No 403 on read:** an invisible register answers 404 on `/api/sparql/{register}`; otherwise fewer rows, as the list endpoint. Writes answer as the object API does (section 5.4).
- **SERVICE:** remote data is outside the engine; the local half of every query still goes through it.

## 5. SPARQL 1.1 Update through ObjectService (decision 5)

### 5.1 Endpoint

`POST /api/sparql/update` with `application/sparql-update` or form `update=…`. Authenticated only, `#[NoAdminRequired]`, `#[UserRateLimit(limit: 60, period: 60)]`, `#[Sheddable]`. No `#[NoCSRFRequired]` (ADR-054 rule 2): browser callers send `requesttoken` through `@nextcloud/axios`, machine callers authenticate with an app password over Basic auth, which Nextcloud exempts from the token check. Lane H verifies that exemption on the supported Nextcloud versions before the route is opened; if it does not hold, the fallback is `OCS-APIRequest: true` on an OCS route.

### 5.2 Graph-to-object mapping

The graph is the register: `GRAPH </api/ld/{register}>` names where an object lives. Inside a graph, triples are grouped by subject:

| Subject | Meaning |
|---|---|
| An existing thing IRI of this register | Update of that object |
| A thing IRI not yet in this register and in this instance's IRI space | Create with that uuid, if the uuid is free |
| A blank node with an `rdf:type` that maps to a schema of the register | Create; the server mints the IRI and reports it |
| A skolem IRI `{doc}#this/{path}` or a blank node that is the object of a nested-object property | Nested node of the parent object |
| Anything else (a foreign IRI, a bnode without type, a skolem of another graph) | Refused, `foreign_subject` |

Predicates map back through the predicate map to properties; the object term is converted to the property's JSON type (`xsd:integer` to int, relation IRI to uuid, skolem to nested object, `rdf:langString` to the `i18n` object). The result per subject is a JSON patch applied to the current object (or an empty object on create) and handed to `ObjectService::saveObject()`, which runs RBAC (create or update), JSON Schema validation, SHACL validation, relations, audit and events. Nothing is written outside that call.

| Update form | Mapping |
|---|---|
| `INSERT DATA` | Set values: scalar properties take the value, array properties append |
| `DELETE DATA` | Remove values: scalar properties become null when the value matches, array properties lose the element |
| `DELETE WHERE`, `DELETE … INSERT … WHERE` | The WHERE is evaluated as a query (section 3) as the caller; the templates are instantiated per solution and applied as above, per object, in one transaction |
| `DROP GRAPH <thingIRI>`, `CLEAR GRAPH <thingIRI>` | Not valid: objects are not graphs. Refused `graph_is_register` |
| `DROP GRAPH </api/ld/{register}>`, `CLEAR`, `CLEAR ALL`, `DROP ALL` | Refused, `bulk_clear_refused`: register-wide deletion goes through the register API |
| `CREATE GRAPH` | Refused, `register_creation_refused` |
| `LOAD <iri>` | Refused in v1, `unsupported_feature` |
| `COPY`, `MOVE`, `ADD` | Refused, `unsupported_feature` |
| Insert without `GRAPH` | Refused, `graph_required`; the default graph is the union of registers and has no write meaning |

### 5.3 Refusal cases, all before any write

`unknown_predicate` (no property for it in the subject's schema), `metadata_readonly` (`or:created`, `or:updated`, `or:version`, `or:urn`, `or:register`, `or:schema`), `type_change_refused` (an `rdf:type` that differs from the existing object's schema), `type_required` (a create without a type), `schema_not_in_register`, `foreign_subject`, `datatype_mismatch` (a literal that does not convert to the property type), `graph_required`, `cross_graph_subject` (a thing IRI of another register inside this graph), `too_many_objects` (more than 500 objects touched by one request). All are `400` with the subject IRI in the detail.

### 5.4 Transaction, outcome and errors

One request is one database transaction. Every operation is applied in order; the first refusal or failure rolls back everything. RBAC denial from `ObjectService` surfaces as `403 forbidden` (the object API's own semantics; the caller already proved the object exists to them by naming it, or is creating). Validation failure, including a SHACL report, surfaces as `422 validation_failed` with the report under `errors`. Success answers `200` with `application/json` body `{ "created": [thingIRIs], "updated": [thingIRIs], "deleted": [thingIRIs] }` and `204` when the client asks for no body (`Prefer: return=minimal`). The SPARQL protocol requires only a 2xx; the body is how a client learns minted IRIs.

## 6. Federated query with an allowlist (decision 4)

- Administrators maintain `sparql.service_allowlist`: a list of endpoint IRIs. `SERVICE <iri>` with an IRI not on the list is refused with `400 service_not_allowed`, also under `SERVICE SILENT`.
- At call time, every IRI passes `SafeFetchUrl::assert()` (the allowlist entry could point at a DNS name that moves to a private address).
- The call is a bound join: the solutions so far are sent as a `VALUES` block (up to 500 rows per call, more calls when needed), the remote answers JSON results, the adapter joins in PHP. Per call: 5 s timeout, 10,000 rows cap, 2 `SERVICE` clauses per query, 10 remote calls per query. A tripped cap is `422 service_limit_exceeded`.
- `SERVICE SILENT` turns a remote failure (timeout, 5xx, parse error) into an empty result, never a refused IRI.
- Remote results are data, never instructions; IRIs from remote results are not dereferenced.
- The outbound call carries no cookies or credentials, and a `User-Agent` naming OpenRegister.

## 7. Limits

| Limit | Default | Range | Where |
|---|---|---|---|
| Query timeout | 10 s | 1 to 60 s | `max_statement_time` (MariaDB), `MAX_EXECUTION_TIME` (MySQL), `SET LOCAL statement_timeout` (PostgreSQL), plus a PHP wall clock |
| Result rows (SELECT) | 10,000 | 100 to 100,000 | `LIMIT n+1`, then `422 result_cap_exceeded`, or truncated with `or:truncated true` under `Prefer: return=partial` |
| Result triples (CONSTRUCT, DESCRIBE) | 100,000 | 1,000 to 1,000,000 | same |
| Triple patterns per query | 32 | 4 to 128 | After algebra normalisation; `422 query_too_complex` |
| Unpivoted columns per query (X4) | 2,000 | 100 to 10,000 | `422 query_too_complex` |
| Path depth (`*`, `+`) | 8 | 1 to 32 | Recursive CTE depth; cut paths set `or:truncated true` |
| Query text | 64 KiB | fixed | `413 query_too_large` |
| Anonymous rate | 30 per minute per address | fixed | `#[AnonRateLimit(limit: 30, period: 60)]` |
| Authenticated query rate | 240 per minute per user | fixed | `#[UserRateLimit(limit: 240, period: 60)]` |
| Update rate | 60 per minute per user | fixed | `#[UserRateLimit(limit: 60, period: 60)]` |
| Objects per update request | 500 | 1 to 5,000 | `400 too_many_objects` |
| Concurrent queries per principal | 2 | 1 to 8 | Advisory lock, `429` with `Retry-After` |
| SERVICE | 2 clauses, 10 calls, 5 s and 10,000 rows per call | fixed | `422 service_limit_exceeded` |
| Load shedding | on | | `#[Sheddable]`, `503` |

Refused queries are logged with principal, duration, dataset and reason; the query text only at debug level.

The pattern cap and the timeout were measured before they were frozen (task C.4, 28 Dec 2026). `tests/perf/plan-join-timing.php` seeds 1,000,000 objects, half of them in another tenant. It then times chains of 1 to 32 scans joined on an indexed relation column, as one user, through `PlanExecutor`, with the first 100 rows asked for. Ten runs each; with ten runs the p95 column is the slowest run:

| Scans in the chain | MariaDB 10.11 p95 | PostgreSQL 16 p95 |
|---|---|---|
| 2 | 4 ms | 2 ms |
| 6 | 7 ms | 25 ms |
| 8 | 7 ms | 46 ms |
| 12 | 17 ms | 417 ms |
| 16 | 15 ms | 499 ms |
| 32 | 20 ms | 620 ms |
| 3-scan lookup of one object | 1 ms | 1 ms |

MariaDB does not degrade past six patterns. PostgreSQL takes longer from about ten scans on, which is query planning: past its join collapse limits the planner falls back to its genetic search. Even at 32 scans the chain stays under one second, a tenth of the timeout. So the defaults stay as written: 32 triple patterns and a 10 s timeout. These figures cover the first page of a chain; a deep page or a COUNT over a long chain was not timed. The `?s ?p ?o` unpivot is not in this measurement yet, because the unpivot scan (task X4) had not merged.

## 8. What `shacl-validation` gets from this engine (decision 12)

`SparqlQueryServiceInterface` in `lib/Service/Sparql/`:

```
ask(string $query, SparqlDataset $dataset, SparqlPrincipal $principal, ?SparqlBindings $pre = null): bool
select(…): SparqlResultSet
construct(…): iterable<Quad>
```

- **Pre-bound variables** `$this`, `$value`, `$currentShape`, `$shapesGraph` are injected as `VALUES` on the outer group. `$PATH` substitution is the caller's; `SparqlPath::fromShacl()` renders one.
- **Candidate overlay.** `SparqlDataset::withCandidate(array $object, Schema, Register, string $thingIri)` makes the engine treat the candidate as the row of that IRI for one query (X3 `Scan` accepts an inline candidate row that replaces the stored one). This is how an object is validated before it is saved. Bounded at one candidate per query; a bulk save validates per object.
- **Dataset restriction:** `ofRegister(Register)`, `ofThings(string ...$iris)`, `reachableFrom(string $iri, int $hops = 2)` over relation columns.
- **Principal:** `SparqlPrincipal::system()`, decision 12.
- **Prefixes:** `SparqlPrefixes::fromShacl()` turns `sh:declare` into `PREFIX` lines.
- **Limits:** the same caps; a tripped cap throws `SparqlLimitException` and validation fails closed.
- **No HTTP.** DI only.

## 9. API contract

### 9.1 Routes

| Route | Verb | Attributes | Purpose |
|---|---|---|---|
| `/api/sparql` | GET, POST | `PublicPage`, `NoCSRFRequired`, `AnonRateLimit(30/60)`, `UserRateLimit(240/60)`, `Sheddable` | Query over every non-excluded register the principal may read; GET without `query` is the service description |
| `/api/sparql/{register}` | GET, POST | same | Query over one register; 404 when the principal cannot see it |
| `/api/sparql/update` | POST | `NoAdminRequired`, `UserRateLimit(60/60)`, `Sheddable` | SPARQL Update (section 5) |
| `/api/sparql/void` | GET | as `/api/sparql` | VoID and DCAT (9.5) |
| `/api/sparql`, `/api/sparql/{register}`, `/api/sparql/void` | OPTIONS | `PublicPage`, `NoCSRFRequired` | CORS preflight (ADR-002) |
| `/sparql` | GET | `NoAdminRequired` | Query page (screens.md) |
| `/api/settings/sparql` | GET, PUT | `AuthorizedAdminSetting` | Limits, anonymous switch, register exclusions, SERVICE allowlist |

With `sparql.anonymous` off an unauthenticated request answers `401`.

### 9.2 Request forms

`GET ?query=…`, `POST` form `query=…`, `POST application/sparql-query`; `default-graph-uri` and `named-graph-uri` take register IRIs `/api/ld/{register}`, anything else `400 unknown_graph`. `Prefer: return=partial` accepts truncation. Update: `POST application/sparql-update` or form `update=…`, with `using-graph-uri` and `using-named-graph-uri` as register IRIs.

### 9.3 Result media types

| Form | Media types (first is default) |
|---|---|
| SELECT, ASK | `application/sparql-results+json`, `application/sparql-results+xml`, `text/csv`, `text/tab-separated-values` |
| CONSTRUCT, DESCRIBE | `text/turtle`, `application/n-triples`, `application/rdf+xml`, `application/ld+json` |
| Service description, VoID | `text/turtle`, `application/ld+json`, `application/rdf+xml` |
| Update outcome | `application/json` |

`Vary: Accept`; unsupported `Accept` is `406 not_acceptable` with the supported list.

### 9.4 Errors

Body `{"message": "<static>", "code": "<snake_case>", …detail}`; no SQL, no stack traces (ADR-002, ADR-005).

| Status | `code` | When |
|---|---|---|
| 400 | `malformed_query`, `malformed_update` | Parse error; `line`, `column`, `expected` |
| 400 | `unsupported_feature` | `LOAD`, `COPY`, `MOVE`, `ADD`, SQLite `REGEX`, anything marked out |
| 400 | `unknown_graph` | A graph IRI that is not a register IRI |
| 400 | `service_not_allowed` | `SERVICE` IRI not on the allowlist or refused by `SafeFetchUrl` |
| 400 | section 5.3 codes | Update mapping refusals |
| 401 | `authentication_required` | Anonymous while the switch is off, or any Update |
| 403 | `forbidden` | `ObjectService` denies a write |
| 404 | `not_found` | Invisible or unknown register on `/api/sparql/{register}` |
| 406 | `not_acceptable` | |
| 413 | `query_too_large` | |
| 422 | `query_too_complex`, `result_cap_exceeded`, `query_timeout`, `service_limit_exceeded` | Limits; `limit`, `actual` |
| 422 | `validation_failed` | JSON Schema or SHACL report under `errors` |
| 429 | `too_many_requests` | `Retry-After` |
| 503 | `shedding` | `Retry-After` |

### 9.5 Service description, VoID and DCAT

`GET /api/sparql` without `query`: an `sd:Service` with `sd:endpoint`, `sd:supportedLanguage sd:SPARQL11Query` and `sd:SPARQL11Update` (the update endpoint as a second `sd:Service` linked by `rdfs:seeAlso`), `sd:resultFormat` per media type, `sd:feature sd:BasicFederatedQuery` when the allowlist is non-empty, `sd:defaultDataset` with one `sd:namedGraph` per visible register (`sd:name` = `/api/ld/{register}`), `sd:extensionFunction or:search`, and `or:limits`. ETag from the registers' `updated` timestamps.

`GET /api/sparql/void`: per visible register a `void:Dataset` and `dcat:Dataset` (`dcterms:title`, `dcterms:description`, `dcterms:modified`, `void:sparqlEndpoint`, `void:uriSpace`, `void:vocabulary`, `void:triples`, `void:entities`, `void:classes`, `void:properties`, `void:classPartition` per schema, `void:propertyPartition` per predicate), and one `dcat:DataService` (`dcat:endpointURL`, `dcat:endpointDescription`, `dcat:servesDataset`, `dcterms:conformsTo <https://www.w3.org/TR/sparql11-protocol/>`). Counts come from a nightly `VoidStatisticsJob` that runs the engine's count queries as the `public` principal and as an administrator; everyone but administrators gets the public counts with `or:countsFor "public"`. `void:triples` per schema is `entities × visible properties with a value`, computed by the same job.

### 9.6 Example: GGM-shaped municipal data

A register imported from GGM v3.0.0 through `schema-import-external-sources` carries the GGM class IRI in `configuration['x-rdf-class']` and GGM predicate IRIs in `configuration.jsonld.properties`, so the predicate map speaks GGM unchanged:

```sparql
PREFIX ggm: <…the GGM namespace as imported…>
PREFIX or:  <https://openregister.app/ns#>
SELECT ?pand ?bouwjaar ?straat (COUNT(?vergunning) AS ?vergunningen)
FROM <https://gemeente.example/index.php/apps/openregister/api/ld/bag>
FROM <https://gemeente.example/index.php/apps/openregister/api/ld/vergunningen>
WHERE {
  ?pand a ggm:Pand ; ggm:bouwjaar ?bouwjaar ; ggm:heeftAdres ?adres .
  ?adres ggm:straatnaam ?straat .
  OPTIONAL { ?vergunning ggm:betreftPand ?pand }
  FILTER (?bouwjaar < 1950 && or:search(?pand, "monument"))
}
GROUP BY ?pand ?bouwjaar ?straat
ORDER BY DESC(?vergunningen)
LIMIT 50
```

The planner produces: `Scan(bag/pand, filter bouwjaar < 1950, _search "monument")` joined on `heeftAdres` to `Scan(bag/adres)`, left-joined on `betreftPand` to `Scan(vergunningen/vergunning)`, then `Group`, `Sort`, `Slice`. Each scan carries the engine's RBAC; the anonymous caller sees only permits whose publication window is open.

## 10. Decisions (Ruben, 25 Dec 2026)

The first draft listed fourteen open questions. Ruben answered all of them, and added the rule that SPARQL is an adapter over the magic engine. Recorded here; the design above assumes them.

1. **Index by default:** moot, there is no index. Every register is queryable by default; an administrator can exclude one.
2. **Subset:** full SPARQL 1.1 Query including `*` and `+` paths with depth cap 8.
3. **Parser:** own, no ARC2.
4. **SERVICE:** in v1, with an administrator allowlist and `SafeFetchUrl` (section 6). Overrides the draft's recommendation.
5. **Update:** in v1, through `ObjectService` so the engine does RBAC and validation including SHACL (section 5). Overrides the draft's recommendation.
6. **Anonymous querying:** on by default following the RBAC `public` rules, with the switch.
7. **Nested nodes:** skolem IRIs under the thing IRI. With the thing IRI `{doc}#this` of the RDF design (#17092), the shared convention is `{doc}#this/{property}`, for example `{doc}#this/adres`.
8. **Defaults:** 10 s, 10,000 rows, 32 patterns, 2 concurrent.
9. **Storage:** the per-register magic tables; cross-register queries are a union across registers inside the engine.
10. **Query page:** Yasgui 4.6.2 on its own `/sparql` page with NL Design tokens.
11. **Public metadata predicates:** `or:register`, `or:schema`, `or:urn`, `or:version`, `or:created`, `or:updated`, `or:name`, `or:description`; never owner or groups.
12. **SHACL constraint queries** run as the system principal.
13. **Full-text:** `or:search` in v1, mapped onto the engine's `_search`. Overrides the draft's recommendation.
14. **Query page and VoID** may ship after the endpoint.

From the RDF design: object IRIs follow the linked-data standard (separate thing and document IRIs with 303 or hash); the register IRI `/api/ld/{register}` is the graph name.

### 10.1 Still open

Two build-time verifications, not decisions:

- **CSRF posture of the update endpoint** (5.1): confirm on the supported Nextcloud versions that an app-password Basic-auth request passes without `requesttoken`; otherwise use an OCS route with `OCS-APIRequest: true`. Lane H, first task.
  **Checked (H.1, December 2026):** the assumption does not hold. On Nextcloud 32, 33, 34 and 35 (`Request::passesCSRFCheck`, `Request::cookieCheckRequired`, `SecurityMiddleware::isInvalidCSRFRequired`) a Basic-auth request with an app password is not exempt from the CSRF check on a plain controller route: without `requesttoken` it is refused, and the `OCSController` exception covers OCS controllers only. The check does accept any request carrying a non-empty `OCS-APIRequest` header, and that header also skips the strict-cookie check. **Decision:** the route stays a plain `POST /api/sparql/update` without `#[NoCSRFRequired]`. Browsers send `requesttoken`; machine clients send `OCS-APIRequest: true` with their app password. No OCS route is needed, and the protocol documentation names the header.
- **`JSON_TABLE` on MariaDB** (X5): available from 10.6; confirm the minimum MariaDB OpenRegister supports is 10.6 or higher, otherwise X5 falls back to a `UNION ALL` over a bounded number of array indexes on MariaDB. Lane D, first task.

## 11. Risks

| Risk | Mitigation |
|---|---|
| The plan compiler (X3) grows into a second query engine next to `searchObjects` | X3 is implemented as the engine's internal representation; `searchObjects` compiles its flat query into a one-`Scan` plan in the same PR, so there is one executor. GraphQL adopts the plan in a follow-up |
| Unpivot (X4) over many schemas produces huge `UNION ALL` statements | Column cap of 2,000, dataset restriction by `FROM`, type-bound patterns planned first so `?p` scans are rare |
| Join planning degrades past six patterns on MariaDB | Pattern cap, timeout, measured on a 1M-object fixture in lane C before the cap defaults are frozen. Measured in C.4: MariaDB does not degrade, and PostgreSQL stays under 1 s at 32 scans (section 7) |
| Update maps a triple set onto an object the user did not mean | Writes only through `ObjectService`, one transaction per request, the refusal list of 5.3, the 500-object cap, and the outcome body naming every IRI touched |
| SERVICE as SSRF | Allowlist, `SafeFetchUrl` at call time, no credentials outbound, caps, `SILENT` never hides a refused IRI |
| Value-dependent property RBAC rule | Predicate hidden for the whole schema for that caller, fail closed |
| `rdf-serialisation` IRI rule changes after the adapter ships | Only `IriResolver` (X2) changes; nothing is stored |
| SQLite in CI lacks `REGEX` and has weaker JSON functions | `unsupported_feature` for `REGEX`; conformance tests marked required on MariaDB and PostgreSQL |

## 12. Test plan

- **Conformance:** the W3C SPARQL 1.1 Query and Update test suites, loaded as objects of a generated schema per test graph, run per dialect; committed pass list that may only grow.
- **RBAC:** a differential test that `SELECT ?s WHERE { ?s a <schemaType> }` equals the IRIs `GET /api/objects/{register}/{schema}` lists for the same principal; property-based leak tests for `COUNT`, `ASK`, `OPTIONAL`, `FILTER`, `?p` enumeration.
- **Update:** every refusal code; a round trip `INSERT DATA` then `GET /api/objects` then `DELETE DATA`; a SHACL failure rolling back a multi-object request.
- **SERVICE:** allowlist refusal, `SafeFetchUrl` refusal of a private address, bound join against a stub endpoint, `SILENT` semantics.
- **Protocol:** Newman collection `tests/integration/openregister-sparql.postman_collection.json` for every media type and error code.
- **E2E:** Playwright on the query page: run, switch view, download, error display, update with confirmation.
- **Performance:** 1M-object fixture; p95 under 500 ms for the GGM example on MariaDB and PostgreSQL; `?s ?p ?o` must hit a cap, not the timeout.
