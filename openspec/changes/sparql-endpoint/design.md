# Design: SPARQL endpoint over register data

Status: proposed. Designed 25 Dec 2026 under one hard constraint from Ruben: OpenRegister functions without sidecars. The endpoint runs in PHP on OpenRegister's own database.

## 1. What already exists, and what this builds on

| Existing piece | Where | Reused for |
|---|---|---|
| JSON-LD view of an object: `@id`, `@type`, per-schema `@context`, vocabulary mapping in `schema.configuration.jsonld` | `lib/Service/JsonLd/JsonLdSerializer`, `JsonLdContextService`; spec `json-ld-output` | The triple index is the RDF form of exactly this view. One object, one named graph. |
| Stable object IRIs, Turtle and RDF/XML writers | sibling change `rdf-serialisation` | Subject IRIs and CONSTRUCT result serialisation. |
| RDF library `sweetrdf/easyrdf` 1.20.0 (BSD-3-Clause, released 22 Dec 2026) | `schema-import-external-sources` design 6b | Serialising CONSTRUCT and DESCRIBE results, parsing the SHACL `sh:select` prefixes. Not used as a query engine: it has none. |
| Row-level RBAC as SQL: `MagicAccessPredicateInterface::rbacRowPredicateSql(Schema, Register)` returns the predicate the list endpoint ANDs into its WHERE, `1 = 0` for deny-all, null for an administrator | `lib/Db/MagicMapper/MagicRbacHandler`, `MagicAccessPredicateInterface`; spec `rbac-scopes`, `rbac-default-deny` | The visibility predicate of the SPARQL engine. The same SQL, so the two cannot drift. |
| Organisation boundary and the `public` pseudo-group, `$now` dynamic variable for publication windows | `MagicOrganizationHandler`, `OrganisationBoundary`; spec `organisation-tenancy-scope`, `deprecate-published-metadata` | Tenant scoping and anonymous access. |
| Property-level RBAC: `PropertyRbacHandler::couldReadProperty(Schema, string)` and `filterReadableProperties` | `lib/Service/PropertyRbacHandler` | Predicate exclusion per schema and caller. |
| Field encryption, write-only properties | `FieldEncryptionHandler`, `PropertyRbacHandler::stripWriteOnlyProperties` | Never indexed. |
| GraphQL endpoint: parse, resolve under RBAC, rate limits, `#[Sheddable]`, admin query console with `READ_ONLY` refusal and result caps | `lib/Search/Controller/GraphQLController`, `lib/Service/GraphQL/*`; spec `admin-query-console` | Controller posture, limit vocabulary, the pattern "parse first, refuse before running". |
| Object write events and after-commit queue | `ObjectCreatedEvent`, `ObjectUpdatedEvent`, `ObjectDeletedEvent`, `lib/Db/AfterCommitQueue`, `MagicMapper/DeferredChangeEvents` | Keeping the index current. |
| Outbound URL guard | `lib/Service/Security/SafeFetchUrl::assert()` | Only relevant when `SERVICE` is allowed in a later change. |
| No external search index | spec `search-index` | The rule this design keeps. |

## 2. Architecture: the comparison and the decision

Three families were compared. Every product and package below was checked against its real source on 25 Dec 2026 (packagist.org `p2` metadata, GitHub repository metadata, npm registry).

### 2.1 The candidates

| | (a) Translate SPARQL to OpenRegister's query layer | (b) Triplestore sidecar synced from events | (c) In-app PHP engine over a triple index in OpenRegister's database |
|---|---|---|---|
| What runs the query | `MagicMapper` list queries, one per schema, joined in PHP | Oxigraph (Apache-2.0 or MIT, pushed 23 Dec 2026), Apache Jena Fuseki (Apache-2.0, 24 Dec 2026), QLever (Apache-2.0, 22 Dec 2026), Virtuoso Open Source (GPL-2.0, 16 Nov 2026), as an ExApp like `openzaak`/`openklant` | Own SPARQL 1.1 parser and algebra in PHP, compiled to one SQL statement over `oc_openregister_triples`, run through `IDBConnection` |
| Licence | n/a (own code) | Permissive except Virtuoso | Own code, EUPL-1.2. No GPL dependency |
| Footprint | None | 200 MB to several GB RAM per store, one more container, one more image to patch | One table, roughly 150 B per triple plus indexes. About 25 triples per object: 1M objects is in the order of 4 GB |
| Sync model and lag | None, queries hit live rows | Event listener posts graph updates over HTTP; lag of seconds, unbounded when the store is down; a replay queue is needed | Same transaction as the object write. Read-your-writes. Bulk imports may defer to a background job, then the index says so |
| Consistency | Exact | Eventually consistent; an object deleted a second ago still answers | Exact, except during an explicit deferred bulk load |
| RBAC enforcement | Inherited from the list endpoint | Must be re-implemented in the store (per-user named graphs explode in count, query rewriting in a foreign engine, or post-filtering which leaks through aggregates) | The list endpoint's own `rbacRowPredicateSql` ANDed into every triple pattern before the join. No second RBAC implementation |
| Operational cost | None | Highest: one more service to deploy, monitor, back up, secure, and keep in sync | A table that grows with the data and a reindex command |
| SPARQL 1.1 coverage | Star queries over one schema only. No cross-object joins beyond `_extend`, no UNION across types, no property paths, no aggregates across schemas, no CONSTRUCT over several schemas. Most of the grammar becomes `unsupported_feature` | Complete | Near complete. See 2.3 for the honest subset and its cost |
| Hard constraint "no sidecar" | Satisfied | Violated | Satisfied |

### 2.2 The PHP ecosystem, verified

No maintained, permissively licensed SPARQL 1.1 parser or engine exists for PHP.

| Package | Latest | Licence | Verdict |
|---|---|---|---|
| `semsol/arc2` | 3.1.0, 16 Aug 2024; repository pushed 21 Mar 2026, 39 open issues | GPL-2.0-or-later and W3C | Only candidate with a parser and a store. SPARQL 1.0 plus COUNT, no property paths, no subqueries, no VALUES, no MINUS, no BIND. Store is MySQL only. The GPL is compatible with the `agpl` tag in `info.xml` but drags a GPL obligation into an EUPL codebase. Rejected |
| `sweetrdf/in-memory-store-sqlite` | 2.0.0, 26 Nov 2024; 3 stars; last push 26 Nov 2024 | GPL-2.0 | ARC2's store on SQLite. Same parser limits, dormant, GPL. Rejected |
| `aksw/erfurt` | 1.8.0, Oct 2016; requires Zend Framework 1 and PHP 5.4 | GPL-2.0 | Dead. Rejected |
| `sweetrdf/easyrdf` | 1.20.0, 22 Dec 2026 | BSD-3-Clause | Parsers and serialisers only; `EasyRdf\Sparql\Client` talks to a remote endpoint. Used for result serialisation |
| `sweetrdf/sparql-client` | 0.6.4, 9 Dec 2026 | MIT | Remote client only. Not used |
| `pietercolpaert/hardf` | 0.6.3, 2 Nov 2026 | MIT | Fast Turtle and N-Triples parser. Candidate for `rdf-serialisation` ingest, not for query |
| `bordercloud/sparql`, `benestar/asparagus`, `byjg/sparqllib` | various | CC-BY-SA-4.0, GPL-2.0+, MIT | Query builders and remote clients. Not engines |

Conclusion: the parser and the compiler are own code. The SPARQL 1.1 grammar has 173 productions and is LL(1) with two well-known lookahead spots; a recursive-descent parser in PHP is in the order of 3,000 lines and is a bounded, testable task. The W3C SPARQL 1.1 test suite (W3C licence, test data only, not shipped) is the conformance oracle.

### 2.3 Decision

**Option (c)**: an in-app PHP engine over a triple index in OpenRegister's own database, with option (a) kept as the authority on what a caller may see. Option (b) is not shipped and not recommended. The triple index and its write hook are the seam an optional, off-by-default accelerator could use in a later change; OpenRegister must work fully without one.

Why not (a) alone: a SPARQL endpoint that refuses joins, UNION, paths and aggregates is not a SPARQL endpoint. Every external tool that speaks SPARQL (the GGM tooling, DCAT harvesters, Yasgui, Comunica) sends exactly the shapes (a) cannot translate.

Why (c) is honest about cost: a self-join per triple pattern is how ARC2, Virtuoso's relational core and every "RDF on SQL" store work. MySQL 8, MariaDB 10.6 and PostgreSQL 13 all plan a 6-way self-join on a well-indexed quad table in milliseconds for selective patterns. Unselective patterns (`?s ?p ?o` over everything) are where the limits in section 7 earn their keep.

### 2.4 Feature subset in-process

| Feature | v1 | How | Cost |
|---|---|---|---|
| SELECT, ASK, CONSTRUCT, DESCRIBE | in | Algebra to SQL; CONSTRUCT and DESCRIBE stream rows into an RDF writer | base |
| Basic graph patterns, joins | in | One `oc_openregister_triples` alias per pattern, join on shared variables | linear in patterns |
| OPTIONAL, UNION, MINUS, FILTER, BIND, VALUES | in | LEFT JOIN, UNION ALL with padded columns, NOT EXISTS, WHERE, computed column, inline VALUES or temp table | base |
| EXISTS, NOT EXISTS, subqueries | in | Correlated subqueries, derived tables | base |
| DISTINCT, REDUCED, ORDER BY, LIMIT, OFFSET | in | Native SQL; ORDER BY on typed shadow columns (`o_num`, `o_dt`) so numbers and dates order as values, not strings | base |
| GROUP BY, HAVING, COUNT, SUM, MIN, MAX, AVG, SAMPLE, GROUP_CONCAT | in | Native SQL; `GROUP_CONCAT` is `STRING_AGG` on PostgreSQL | base |
| Built-ins: STR, LANG, LANGMATCHES, DATATYPE, BOUND, IRI, BNODE, COALESCE, IF, sameTerm, isIRI, isBlank, isLiteral, isNumeric, string functions (STRLEN, SUBSTR, UCASE, LCASE, STRSTARTS, STRENDS, CONTAINS, STRBEFORE, STRAFTER, CONCAT, REPLACE, ENCODE_FOR_URI), REGEX, numeric functions (ABS, ROUND, CEIL, FLOOR, RAND), date functions (NOW, YEAR, MONTH, DAY, HOURS, MINUTES, SECONDS, TZ), hash functions (MD5, SHA1, SHA256, SHA512), STRDT, STRLANG, UUID, STRUUID, IN, NOT IN | in | Mapped per dialect in `SqlDialect`. `REGEX` is `REGEXP` on MySQL and MariaDB, `~` on PostgreSQL, flags `i` only | base |
| Property paths: sequence `/`, inverse `^`, alternative `\|`, `?`, negated property set `!` | in | Expanded into joins and unions | fixed-length expansion |
| Property paths `*` and `+` | in, capped | Recursive CTE (`WITH RECURSIVE`, supported on MySQL 8, MariaDB 10.2, PostgreSQL 8.4) with a depth cap, default 8 | bounded by the cap |
| GRAPH, FROM, FROM NAMED | in | Each object is one named graph; `FROM <register IRI>` restricts to a register | base |
| Literal comparison with XSD semantics | in | `o_num` (DECIMAL 38,10) and `o_dt` (DATETIME) shadow columns filled at index time; strings compare on `o_value` | storage |
| Language tags | in | `o_lang` column; `rdf:langString` values come from `i18n` properties when the schema has them | base |
| SERVICE | out | `unsupported_feature` | see section 6 |
| SPARQL Update | out | `read_only` | see section 5 |
| Entailment, custom functions, full-text | out | | |
| Blank node round-tripping across queries | out | Nested objects are skolem IRIs, section 3.2, so stable addressing does not need blank nodes | |

What is not promised: query planning as good as a native store. The engine hands the join order to the database and adds pattern-count and timeout caps. Queries that scan a whole dataset hit the cap. That is the honest price of "no sidecar", and section 10 asks Ruben to confirm it.

## 3. The triple index

### 3.1 Tables

`oc_openregister_triples` (one row per quad):

| Column | Type | Purpose |
|---|---|---|
| `id` | bigint, PK | |
| `register_id`, `schema_id` | int, indexed | Dataset restriction and the RBAC join (section 4) |
| `object_id` | bigint | The magic row the triple belongs to; `graph_iri` is derived from it |
| `graph_iri` | varchar(2048), hashed index `graph_hash` (char 64) | The object IRI, the named graph |
| `s_hash`, `p_hash`, `o_hash` | char(64) each, indexed in the orders SPO, POS, OSP and PSO plus `register_id`-prefixed variants | SHA-256 of the term's canonical N-Triples form; joins compare hashes, never long strings |
| `s_iri` | varchar(2048) | Subject: the object IRI or a skolem IRI |
| `p_iri` | varchar(2048) | Predicate IRI |
| `o_kind` | tinyint | 0 IRI, 1 literal, 2 skolem (nested node) |
| `o_value` | text | Lexical form or IRI |
| `o_lang` | varchar(16), nullable | Language tag |
| `o_datatype` | varchar(255), nullable | Datatype IRI; null means `xsd:string` |
| `o_num` | decimal(38,10), nullable | Numeric shadow for `xsd:integer`, `xsd:decimal`, `xsd:double`, `xsd:boolean` (0 or 1) |
| `o_dt` | datetime(6), nullable | Temporal shadow for `xsd:date`, `xsd:dateTime` |

`oc_openregister_triple_graphs` (one row per indexed object):

| Column | Purpose |
|---|---|
| `object_id`, `register_id`, `schema_id` | |
| `graph_iri`, `graph_hash` | |
| `triple_count` | For VoID counts and the health page |
| `indexed_at`, `object_updated` | Staleness check: `object_updated` must equal the magic row's `_updated` |
| `state` | `current`, `stale`, `excluded` |

Term dictionaries (a separate `terms` table with integer ids) were considered and rejected for v1: they halve storage but add a join per term and make the reindex a two-phase job. Hashes keep every pattern a single-table lookup. Revisit if a deployment exceeds 50M triples.

### 3.2 From object to triples

The mapping is the JSON-LD 1.1 "deserialise JSON-LD to RDF" algorithm applied to the object as `JsonLdSerializer` renders it for a caller with every property visible (field-level RBAC is applied at query time, section 4, not at index time). So:

- Subject: the object IRI (the `@id` rule of `json-ld-output`, replaced by the `rdf-serialisation` rule when it lands).
- `rdf:type`: the `@type` of the JSON-LD view (the `jsonld.type` mapping or the schema term).
- Predicates: the term IRIs of the derived `@context` (vocabulary mapping where configured, register-context fragment terms otherwise).
- Metadata: `or:register`, `or:schema`, `or:urn`, `or:version`, `or:created`, `or:updated`, `or:name`, `or:description`. **Never** `or:owner`, `or:groups` or `_authorization`: owner is a user id, and PII does not enter a public index.
- Relation properties (`"@type": "@id"` in the context): the related object's IRI, resolved from the stored UUID or URI at index time. A dangling relation is indexed as the IRI the UUID would have, so the join exists as soon as the target is indexed.
- Nested objects and array items that are objects: **skolem IRIs** `<objectIRI>#/<json-pointer>`, for example `<…/550e8400>#/adres` and `<…/550e8400>#/contacten/0`. Stable, addressable, no blank-node bookkeeping. Blank nodes do not occur in the index.
- Arrays of scalars: repeated triples, unordered (JSON-LD default). Order is not preserved in v1.
- Typed literals from JSON Schema: `integer` to `xsd:integer`, `number` to `xsd:decimal`, `boolean` to `xsd:boolean`, `format: date` to `xsd:date`, `format: date-time` to `xsd:dateTime`, `format: uri` to an IRI object, everything else `xsd:string`. `i18n` objects (`{"nl": …, "en": …}`) to one `rdf:langString` per language when the schema marks the property as translatable.
- Excluded: encrypted properties, write-only properties, `_files` contents, and any property the schema marks `x-openregister-sparql: false`.

Each object is one named graph. `GRAPH ?g { ?s ?p ?o }` therefore answers "which object states this".

### 3.3 Keeping it current

- **Synchronous by default.** `SaveObject` and the delete path call `TripleIndexWriter::replaceGraph(objectId)` inside the same database transaction as the magic row write: delete the graph's rows, insert the new ones, update `triple_graphs`. A failure rolls back the object write too. Read-your-writes holds.
- **Bulk sessions** (`BulkSaveSession`) buffer triples and flush per 1,000 objects in one multi-row insert. A bulk caller may pass `_sparql_index: 'defer'`; then the graphs are marked `stale` and `TripleReindexJob` (a Nextcloud background job, chunked by 500 objects, resumable) catches up. The service description reports `or:indexState "rebuilding"` while any graph is stale.
- **Schema changes** that alter predicates (`jsonld` mapping, property renames, `x-openregister-sparql`) mark every graph of that schema `stale` and queue the job.
- **Register exclusion:** an administrator can exclude a register (section 9). Exclusion deletes its rows and marks its graphs `excluded`.
- **Rebuild:** `occ openregister:sparql:reindex [--register=<slug>] [--schema=<slug>] [--only-stale]`, chunked, resumable, prints progress; also a button on the admin page that queues the job.
- **Deletes and soft deletes:** both remove the graph. A deleted object is not queryable, which matches the list endpoint.

### 3.4 Database support

MySQL 8.0, MariaDB 10.6 and PostgreSQL 13 and later, the versions OpenRegister already needs. SQLite is development only; property paths with `*` work there too (SQLite 3.8.3 has recursive CTEs), and `REGEX` is unsupported on SQLite and answers `unsupported_feature`. Dialect differences live in one `SqlDialect` class next to the existing `RbacSqlDialect`.

## 4. Access control: the model that holds for arbitrary queries

The rule: **the engine never sees a triple the caller may not read.** Not "filters results afterwards": a `COUNT` or an `ASK` over filtered-out rows would leak that they exist.

### 4.1 Row visibility

For a request the engine builds, once, the **visible-graph relation** `V(object_id)`:

```
V := UNION over every (register, schema) pair in the dataset of
       SELECT _id FROM <magic table of schema>
       WHERE <rbacRowPredicateSql(schema, register)>
         AND <organisation boundary predicate>
         AND _deleted IS NULL
```

- `rbacRowPredicateSql` is `MagicAccessPredicateInterface`'s. Null (administrator) drops the predicate for that pair, `1 = 0` drops the pair. Dynamic variables (`$now`, `$user`, `$groups`) are resolved exactly as the list endpoint resolves them, so publication windows written as `{"read": [{"group": "public", "match": {"publicatieDatum": {"$lte": "$now"}}}]}` work unchanged.
- A pair where `callerQualifiesForAction(schema, 'read')` is false is left out before SQL is built.
- Every triple-pattern alias `t_i` joins `t_i.object_id IN V` (materialised as a temporary table when the dataset holds more than 8 pairs, otherwise inlined). The join happens **before** OPTIONAL, MINUS, EXISTS and aggregation, so no construct in the algebra can observe an invisible triple.
- Object IRIs of invisible objects can still appear as **objects** of visible triples (a relation to a case you cannot open). That is what the list endpoint does too: the UUID is in the visible object's JSON. Their own graphs stay out.

### 4.2 Property visibility

Per (schema, caller) the engine asks `PropertyRbacHandler::couldReadProperty(schema, property)` for every indexed property and derives the set of **hidden predicate IRIs** for that schema. Every alias also carries `NOT (t_i.schema_id = :sid AND t_i.p_hash IN (:hidden))`. Hidden predicates are typically few, so this is a short list per schema. A `FILTER` on a hidden predicate therefore matches nothing, and `?p` enumeration never lists it.

Because index time renders with every property visible and query time hides per caller, there is one index for all callers. There are no per-user named graphs.

### 4.3 Principals

| Principal | How it is built | Sees |
|---|---|---|
| Authenticated user | `IUserSession`, groups from `IGroupManager`, organisation from the active organisation | What `GET /api/objects` would list |
| Anonymous | The `public` pseudo-group, no organisation; `inheritFromPublic` rules apply as in `rbac-scopes` | Published data only. Off by an administrator switch (section 9) |
| Publication link (`public-access-links`) | The link principal of REQ-ABL-001 | Only the graph of its own subject; `/api/sparql?link=<token>` is not offered in v1, the link opens its object through the existing routes |
| System (`SparqlPrincipal::system()`) | Only from PHP, never from HTTP | Everything, for `shacl-validation` (section 8) and the reindex job |

### 4.4 What a 403 looks like

It does not. A caller who may read nothing in a register sees an empty dataset, not an error, exactly like the list endpoint. The one exception: `/api/sparql/{register}` for a register slug the caller cannot see at all answers 404, so existence is not disclosed.

### 4.5 Threats considered

- **Timing and cardinality leaks** through `COUNT`, `ASK`, `OPTIONAL`: closed by joining visibility before the algebra.
- **Hidden property leak through `FILTER` or `ORDER BY`:** closed by predicate exclusion on the alias.
- **Cross-tenant leak through relations:** a relation IRI to another tenant's object is a string in the visible object; the target graph is absent.
- **Denial of service:** section 7.
- **Injection:** the compiler emits parameterised SQL; every literal is a bound parameter; IRIs and language tags are validated against the SPARQL grammar before compilation.
- **Error oracle:** parse errors return line and column of the SPARQL text only; SQL errors return a static message and are logged.

## 5. SPARQL 1.1 Update: out

Every write in OpenRegister goes through schema validation, RBAC, audit, relations and events. A SPARQL `INSERT` cannot carry a partial object through that path. Update requests are parsed far enough to be recognised and answered with `400 read_only`. A later change may map `INSERT DATA { GRAPH <objectIRI> { … } }` and `DROP GRAPH <objectIRI>` onto `PUT` and `DELETE` of one object, going through `ObjectService`. That mapping is the `rdf-serialisation` ingest path, not this one.

## 6. Federated query: out, with the door described

`SERVICE <iri> { … }` is answered with `400 unsupported_feature` naming `SERVICE`. The risk is server-side request forgery: a query is user input and `SERVICE` is a URL fetch from inside the instance. If a later change allows it, the rules are: an administrator allowlist of endpoint IRIs, every IRI through `SafeFetchUrl::assert()` at query time (not only at allowlist time, the allowlist entry could point at a DNS name that moves), a per-call timeout, a result cap per `SERVICE` call, and `SERVICE SILENT` never hides a refused IRI. The algebra already carries a `Service` node so the parser does not change.

## 7. Limits

| Limit | Default | Range | Where |
|---|---|---|---|
| Query timeout | 10 s | 1 to 60 s | `SET STATEMENT max_statement_time` (MariaDB), `MAX_EXECUTION_TIME` hint (MySQL), `SET LOCAL statement_timeout` (PostgreSQL), plus a PHP wall-clock guard |
| Result rows (SELECT) | 10,000 | 100 to 100,000 | `LIMIT n+1`, then `422 result_cap_exceeded` with the cap in the body, or a truncated result with `or:truncated true` when the client sent `Prefer: return=partial` |
| Result triples (CONSTRUCT, DESCRIBE) | 100,000 | 1,000 to 1,000,000 | Same mechanism |
| Triple patterns per query | 32 | 4 to 128 | Counted after algebra normalisation; `422 query_too_complex` |
| Property path depth (`*`, `+`) | 8 | 1 to 32 | Recursive CTE depth; a path that is cut at the cap sets `or:truncated true` |
| Query text | 64 KiB | fixed | `413 query_too_large` |
| Anonymous rate | 30 per minute per IP | fixed | `#[AnonRateLimit(limit: 30, period: 60)]`, same as GraphQL |
| Authenticated rate | 240 per minute per user | fixed | `#[UserRateLimit(limit: 240, period: 60)]` |
| Concurrent queries per principal | 2 | 1 to 8 | Advisory lock, `429 too_many_requests` with `Retry-After` |
| Load shedding | on | | `#[Sheddable]`, `503` under pressure as elsewhere |

Administrators change defaults on the admin page (section 9). Every refused query is logged with its principal, duration and reason; the SPARQL text is logged only at debug level.

## 8. What `shacl-validation` gets from this engine

`SparqlQueryServiceInterface` in `lib/Service/Sparql/`:

```
ask(string $query, SparqlDataset $dataset, SparqlPrincipal $principal, SparqlBindings $pre = null): bool
select(string $query, SparqlDataset $dataset, SparqlPrincipal $principal, SparqlBindings $pre = null): SparqlResultSet
construct(string $query, …): iterable<Quad>
```

- **Pre-bound variables.** `$this`, `$PATH`, `$value`, `$shapesGraph`, `$currentShape` per SHACL-SPARQL are injected as `VALUES` on the outer group. `$PATH` substitution of a property path into the query text is the caller's job; the engine exposes `SparqlPath::fromShacl(array $pathNode): string` to render one.
- **Overlay graph.** `SparqlDataset::withOverlay(iterable<Quad> $quads)` unions an in-memory set of quads with the stored index for one query. This is how the object **about to be saved** is validated before it exists in the index: `TripleExtractor::fromObject(array $object, Schema, Register, string $iri)` produces its quads, the overlay replaces the stored graph of the same IRI, and the constraint query runs over "the store as it would be". Technically a temporary table or an inline `VALUES` relation unioned into every alias, bounded at 10,000 overlay quads.
- **Dataset restriction.** `SparqlDataset::ofGraphs(string ...$iris)`, `::ofRegister(Register)`, `::reachableFrom(string $iri, int $hops)` keep a constraint query to the focus node's neighbourhood. `reachableFrom` follows relation triples up to `$hops` (default 2).
- **Principal.** Validation runs as `SparqlPrincipal::system()` so a rule can reference a property the writer may not read. `shacl-validation` decides whether that is right; the engine offers both.
- **Prefixes.** `sh:prefixes` and `sh:declare` are turned into `PREFIX` lines by `SparqlPrefixes::fromShacl()`.
- **Limits.** The embedded call uses the same timeout and complexity caps; a validation that trips them fails closed with `sh:resultMessage "constraint query exceeded limits"`, never passes silently.
- **No HTTP.** The interface is DI only; the controller is one more caller of it.

## 9. API contract

### 9.1 Routes

| Route | Verb | Auth | Purpose |
|---|---|---|---|
| `/api/sparql` | GET, POST | `#[PublicPage]` `#[NoCSRFRequired]` `#[AnonRateLimit]` `#[UserRateLimit]` `#[Sheddable]` | Query over every register the principal may read. GET without `query` answers the service description |
| `/api/sparql/{register}` | GET, POST | same | Query over one register; 404 when the principal cannot see it |
| `/api/sparql/void` | GET | same | VoID and DCAT description of the dataset (section 9.5) |
| `/api/sparql`, `/api/sparql/{register}`, `/api/sparql/void` | OPTIONS | `#[PublicPage]` `#[NoCSRFRequired]` | CORS preflight, as ADR-002 asks for public endpoints |
| `/sparql` | GET | `#[NoAdminRequired]` | The query page (screens.md) |
| `/api/settings/sparql` | GET, PUT | `#[AuthorizedAdminSetting]` | Limits, anonymous switch, register exclusions, index health |
| `/api/settings/sparql/reindex` | POST | `#[AuthorizedAdminSetting]` | Queue the reindex job |

Anonymous access is honoured only when the administrator switch `sparql.anonymous` is on (default on, section 10 Q6); off, an unauthenticated request answers 401.

### 9.2 Request forms (SPARQL 1.1 Protocol)

- `GET ?query=…&default-graph-uri=…&named-graph-uri=…`
- `POST` with `Content-Type: application/x-www-form-urlencoded`, body `query=…`
- `POST` with `Content-Type: application/sparql-query`, body is the query
- `default-graph-uri` and `named-graph-uri` accept register IRIs (the register `@context` URL of `json-ld-output`) and object IRIs. Anything else answers `400 unknown_graph`.
- `Prefer: return=partial` accepts a truncated result instead of `422` at a cap.

### 9.3 Result media types

| Query form | Media types (first is the default) |
|---|---|
| SELECT, ASK | `application/sparql-results+json`, `application/sparql-results+xml`, `text/csv`, `text/tab-separated-values` |
| CONSTRUCT, DESCRIBE | `text/turtle`, `application/n-triples`, `application/rdf+xml`, `application/ld+json` |
| Service description | `text/turtle`, `application/ld+json`, `application/rdf+xml` |

Content negotiation on `Accept` with `Vary: Accept`; an unsupported `Accept` answers `406`. `application/json` on SELECT is accepted as an alias of the JSON results format for browsers.

### 9.4 Errors

Body shape per ADR-002 and ADR-050: `{"message": "<static text>", "code": "<snake_case>", …detail}`. No stack traces, no SQL.

| Status | `code` | When | Detail |
|---|---|---|---|
| 400 | `malformed_query` | Parse error | `line`, `column`, `expected` |
| 400 | `unsupported_feature` | `SERVICE`, SQLite `REGEX`, anything in section 2.4 marked out | `feature` |
| 400 | `read_only` | An Update request | |
| 400 | `unknown_graph` | A `FROM` or protocol graph IRI that is neither a register nor an object IRI | `iri` |
| 401 | `authentication_required` | Anonymous request while `sparql.anonymous` is off | |
| 404 | `not_found` | `/api/sparql/{register}` for an invisible or unknown register | |
| 406 | `not_acceptable` | No supported media type in `Accept` | `supported` |
| 413 | `query_too_large` | Query text over 64 KiB | |
| 422 | `query_too_complex` | Pattern or path cap | `limit`, `actual` |
| 422 | `result_cap_exceeded` | Row or triple cap without `Prefer: return=partial` | `limit` |
| 422 | `query_timeout` | Timeout | `limit` |
| 429 | `too_many_requests` | Rate or concurrency limit | `Retry-After` header |
| 503 | `shedding` | Load shedding | `Retry-After` header |

Timeouts are `422`, not `503` or `504`: the same query will time out again, so it is the request that must change.

### 9.5 Service description, VoID and DCAT

`GET /api/sparql` without `query` returns a SPARQL 1.1 Service Description:

- `sd:Service` with `sd:endpoint`, `sd:supportedLanguage sd:SPARQL11Query`, `sd:resultFormat` for every media type of 9.3, `sd:feature sd:DereferencesURIs` absent (no `SERVICE`), `sd:defaultDataset`.
- `sd:defaultDataset` lists one `sd:namedGraph` per register the principal may see, with `sd:name` the register IRI and `sd:graph` a `void:Dataset`.
- `or:indexState` (`current` or `rebuilding`) and `or:limits` (timeout, row cap, pattern cap) so a client can adapt.

`GET /api/sparql/void` returns, for the registers the principal may see:

- Per register a `void:Dataset` that is also a `dcat:Dataset`: `dcterms:title`, `dcterms:description`, `dcterms:modified`, `void:sparqlEndpoint`, `void:triples`, `void:entities`, `void:classes`, `void:properties`, `void:classPartition` per schema with `void:class` and `void:entities`, `void:propertyPartition` per predicate with `void:triples`, `void:vocabulary` per distinct vocabulary namespace in the context, `void:uriSpace` the object IRI prefix of the register.
- One `dcat:DataService` for the endpoint with `dcat:endpointURL`, `dcat:endpointDescription` (the service description URL), `dcat:servesDataset` each register, `dcterms:conformsTo <https://www.w3.org/TR/sparql11-protocol/>`.
- Counts come from `triple_graphs` and a nightly `VoidStatisticsJob` that writes per-schema and per-predicate counts to app config; the document carries `dcterms:modified` of the last count. Counts are computed for the visible dataset of the `public` principal and of the administrator; an authenticated non-admin gets the public counts (an approximation stated with `or:countsFor "public"`), never per-user counts, because counting per user is a query of its own.

### 9.6 Example: GGM-shaped municipal data

A register imported from GGM v3.0.0 through `schema-import-external-sources` carries the GGM class IRI in `configuration['x-rdf-class']` and the GGM predicate IRIs in `configuration.jsonld.properties`, so its triples use the GGM vocabulary unchanged. With `ggm:` bound to the namespace the import stored, a client asks:

```sparql
PREFIX ggm: <…the GGM namespace as imported…>
PREFIX or:  <https://openregister.app/ns#>
SELECT ?pand ?bouwjaar ?straat (COUNT(?vergunning) AS ?vergunningen)
FROM <https://gemeente.example/index.php/apps/openregister/api/contexts/bag>
FROM <https://gemeente.example/index.php/apps/openregister/api/contexts/vergunningen>
WHERE {
  ?pand a ggm:Pand ; ggm:bouwjaar ?bouwjaar ; ggm:heeftAdres ?adres .
  ?adres ggm:straatnaam ?straat .
  OPTIONAL { ?vergunning ggm:betreftPand ?pand }
  FILTER (?bouwjaar < 1950)
}
GROUP BY ?pand ?bouwjaar ?straat
ORDER BY DESC(?vergunningen)
LIMIT 50
```

The two `FROM` clauses pick two registers; the join crosses them on the object IRI; the anonymous caller sees only the permits whose publication window is open, because the row predicate carries `$now`.

## 10. Open questions for Ruben

Each with a recommendation. The design above assumes the recommendation.

1. **Index every register by default, or opt in per register?** Recommendation: index by default, administrators exclude. An empty endpoint teaches nobody anything, and the cost is bounded (about 4 GB per million objects).
2. **Which SPARQL 1.1 subset ships in v1?** Recommendation: everything in section 2.4 marked "in", including `*` and `+` paths behind a depth cap of 8 through recursive CTEs, and nothing marked "out". The cost is accepted: unselective queries hit the limits of section 7, and the engine does not plan joins itself.
3. **Own parser, or `semsol/arc2` (GPL-2.0-or-later)?** Recommendation: own parser. ARC2 covers SPARQL 1.0 with a few 1.1 extras, its store is MySQL-only, the last release is August 2024, and the GPL would enter an EUPL codebase.
4. **`SERVICE` in v1?** Recommendation: out. Section 6 describes the later door with `SafeFetchUrl` and an allowlist.
5. **SPARQL Update in v1?** Recommendation: out. A later change maps `INSERT DATA` of one graph onto an object write through `ObjectService`.
6. **Anonymous querying: on by default (following RBAC `public` rules) or off until an administrator enables it?** Recommendation: on, because the context documents and the JSON-LD of published objects are already anonymous, and the rate limit and caps bound the cost. Keep the switch.
7. **Nested objects as skolem IRIs under the object IRI, or as blank nodes?** Recommendation: skolem IRIs (`<objectIRI>#/adres`). Blank nodes cannot be addressed across queries and complicate `rdf-serialisation`.
8. **Defaults: 10 s timeout, 10,000 rows, 32 patterns, 2 concurrent per principal?** Recommendation: yes; all administrator-adjustable in the stated ranges.
9. **One quad table for all registers, or one table per register like the magic tables?** Recommendation: one table with `register_id` first in the composite indexes. Cross-register joins are the point of SPARQL, and per-register tables would need a UNION per pattern.
10. **Query page: bundle `@zazuko/yasgui` 4.6.2 (MIT, the maintained fork, the original TriplyDB repository is archived, last push April 2026) or write an own editor on CodeMirror?** Recommendation: Yasgui, themed with NL Design tokens, as its own page `/sparql`. An own editor is a month of work for a worse result.
11. **Which metadata triples are public?** Recommendation: `or:register`, `or:schema`, `or:urn`, `or:version`, `or:created`, `or:updated`, `or:name`, `or:description`. Never `or:owner` or groups.
12. **Does `shacl-validation` run constraint queries as the system principal or as the writer?** Recommendation: system, so a rule may read what the writer may not. The engine offers both; the SHACL change decides.
13. **Full-text search as a SPARQL function (`or:search`) in a later change?** Recommendation: later. It needs a function extension point and the `_search` semantics of the list endpoint.
14. **Lane H (query page) and lane K (VoID counts job) may ship after the endpoint.** Recommendation: yes, the endpoint is useful to machines first.

## 11. Risks

| Risk | Mitigation |
|---|---|
| Join planning on MariaDB degrades past six patterns on unselective data | Pattern cap, timeout, composite indexes in four orders, `register_id` leading column; measured in lane C with a 1M-triple fixture before the cap defaults are frozen |
| Index write cost slows bulk imports | Multi-row inserts per 1,000 objects, `_sparql_index: 'defer'`, background catch-up |
| `rdf-serialisation` changes the IRI rule after the index exists | `graph_iri` and `s_iri` are derived columns; a rule change marks every graph stale and the job rewrites them |
| Property RBAC rule that depends on object values (`match`) | `couldReadProperty` is schema-level; a value-dependent property rule falls back to hiding the predicate for the whole schema for that caller (fail closed), stated in the spec |
| The `public` counts in VoID leak the existence of unpublished data | Counts are computed as the `public` principal; per-user counts are never produced |
| SQLite in CI lacks `REGEX` | `unsupported_feature` on SQLite, conformance suite marks those tests skipped there and required on MariaDB and PostgreSQL |

## 12. Test plan

- **Conformance:** the W3C SPARQL 1.1 Query test suite (data-r2 and data-sparql11), loaded into the overlay graph, run per dialect; the pass list is committed and may only grow.
- **RBAC:** property-based tests that, for a random query and a random principal, every binding's graph is in `V` and no binding touches a hidden predicate; and a differential test that `SELECT ?s WHERE { ?s a <schemaType> }` returns exactly the IRIs `GET /api/objects/{register}/{schema}` lists for the same principal.
- **Protocol:** a Newman collection `tests/integration/openregister-sparql.postman_collection.json` for every media type and error code.
- **Index:** PHPUnit for extraction (every JSON Schema type and format), synchronous replace, deferred catch-up, reindex resumption.
- **E2E:** Playwright on the query page: run, switch result view, download, error display.
- **Performance:** a 1M-triple fixture; p95 under 500 ms for the GGM example of 9.6 on MariaDB and PostgreSQL; a `?s ?p ?o` scan must hit the cap, not the timeout.
