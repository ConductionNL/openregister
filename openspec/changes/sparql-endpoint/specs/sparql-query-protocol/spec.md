---
status: proposed
---

# sparql-query-protocol Specification

## Purpose

Answer SPARQL 1.1 queries over register data through the SPARQL 1.1 Protocol, inside OpenRegister, through the magic engine. SELECT, ASK, CONSTRUCT and DESCRIBE; results in the standard media types; every refusal a stable error code; every query bounded by limits an administrator sets. The graph is the register, named `/api/ld/{register}`.

## ADDED Requirements

### Requirement: The endpoint MUST accept the three SPARQL 1.1 Protocol request forms (REQ-SPQ-001)

`GET /api/sparql` with a `query` parameter, `POST /api/sparql` with `application/x-www-form-urlencoded` and a `query` field, and `POST /api/sparql` with `Content-Type: application/sparql-query` MUST all run the same query. `default-graph-uri` and `named-graph-uri` MUST be accepted in all three forms and MUST name register IRIs. `/api/sparql/{register}` MUST accept the same forms over one register.

#### Scenario: GET with a query parameter
- GIVEN a user who may read register `bag`
- WHEN they send `GET /api/sparql?query=SELECT * WHERE { ?s ?p ?o } LIMIT 1`
- THEN the response is 200 with `Content-Type: application/sparql-results+json`
- @e2e exclude {protocol surface without UI; Newman collection tests/integration/openregister-sparql.postman_collection.json}

#### Scenario: POST with a direct query body
- GIVEN the same user
- WHEN they send `POST /api/sparql` with `Content-Type: application/sparql-query` and the same query as body
- THEN the response is identical to the GET response
- @e2e exclude {protocol surface; Newman}

#### Scenario: Register-scoped endpoint
- GIVEN registers `bag` and `vergunningen`, both readable
- WHEN the user sends the query to `/api/sparql/bag`
- THEN every binding of `?s` is a thing IRI of register `bag` and none of `vergunningen`
- @e2e exclude {protocol surface; Newman}

### Requirement: The engine MUST execute the SPARQL 1.1 Query subset stated in the design (REQ-SPQ-002)

Through the plan of `sparql-engine-adapter`, the adapter MUST execute SELECT, ASK, CONSTRUCT and DESCRIBE with basic graph patterns, OPTIONAL, UNION, MINUS, FILTER, BIND, VALUES, EXISTS, NOT EXISTS, subqueries, DISTINCT, REDUCED, ORDER BY, LIMIT, OFFSET, GROUP BY, HAVING, the aggregates COUNT, SUM, MIN, MAX, AVG, SAMPLE and GROUP_CONCAT, the built-in functions of design section 2.4, property paths with `/`, `^`, `|`, `?`, `!`, and `*` and `+` bounded by the path depth limit, and GRAPH, FROM and FROM NAMED over register IRIs. The pass list of the W3C SPARQL 1.1 Query test suite MUST be committed and MUST NOT shrink.

#### Scenario: Cross-register join with aggregation
- GIVEN register `bag` with `Pand` objects and register `vergunningen` with `Vergunning` objects relating to them
- WHEN a user runs the GGM query of design section 9.6
- THEN each row carries one `?pand` with its `?bouwjaar`, `?straat` and the count of related permits, ordered by that count descending
- @e2e exclude {engine semantics; PHPUnit conformance suite tests/Unit/Service/Sparql}

#### Scenario: Transitive property path stops at the depth cap
- GIVEN a chain of 12 objects linked by `ex:parent` and a path depth limit of 8
- WHEN a user runs `SELECT ?a WHERE { <leaf> ex:parent+ ?a }`
- THEN at most 8 ancestors are returned and the JSON `head` carries `"or:truncated": true`
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: Numbers compare as numbers
- GIVEN objects with `bouwjaar` 999 and 1950 in an `integer` column
- WHEN a user runs `SELECT ?s WHERE { ?s ex:bouwjaar ?j FILTER(?j < 1000) }`
- THEN only the object with 999 is returned
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: GRAPH binds the register
- GIVEN object `<iri>` in register `bag`
- WHEN a user runs `SELECT ?g WHERE { GRAPH ?g { <iri> ?p ?o } }`
- THEN every `?g` equals `…/api/ld/bag`
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: Every SPARQL 1.1 terminal is a token
- GIVEN text with an IRI, a prefixed name, a string literal with a language tag, a literal with a datatype, an integer, a decimal, a double, a variable, a blank node label and a comment
- WHEN it is tokenised
- THEN each yields one token of its own type and value, the comment yields none, and each token carries its line and column
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/TokeniserTest.php}

#### Scenario: A character no terminal starts with is refused at its spot
- GIVEN the text `SELECT ?s WHERE { ?s ?p § }`
- WHEN it is tokenised
- THEN it fails with line 1 and the column of `§`
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/TokeniserTest.php}

#### Scenario: A query with optional, union and filter becomes its algebra
- GIVEN `SELECT DISTINCT ?s WHERE { ?s a ex:T . OPTIONAL { ?s ex:n ?n } { ?s ex:a 1 } UNION { ?s ex:b 2 } FILTER(?n > 3) } ORDER BY ?s LIMIT 10`
- WHEN it is parsed
- THEN the tree is Slice over Distinct over Project over OrderBy over Filter over a Join of the LeftJoin (of the BGP and the optional BGP) and the Union, as SPARQL 1.1 section 18.2 translates it
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/QueryParserTest.php}

#### Scenario: Negative syntax names the spot
- GIVEN the query `SELECT ?s WHERE { ?s ?p }`
- WHEN it is parsed
- THEN parsing fails with line 1, a column and the expected token "object"
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/QueryParserTest.php}

#### Scenario: A property path becomes a Path node
- GIVEN `SELECT ?x WHERE { ?s ex:a/ex:b* ?x }`
- WHEN it is parsed
- THEN the pattern is a Path node holding a sequence of `ex:a` and a zero-or-more of `ex:b`
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/PathAndUpdateParserTest.php}

#### Scenario: Fixed-length path counts as patterns
- GIVEN the query `SELECT ?x WHERE { ?s ex:a/ex:b ?x }`
- WHEN it is normalised
- THEN the path becomes two triple patterns joined on a fresh variable and the pattern count is 2
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/NormaliserTest.php}

#### Scenario: W3C syntax tests parse or fail as they should
- GIVEN the positive and negative syntax tests of the W3C SPARQL 1.1 Query and Update test suites
- WHEN each is parsed
- THEN every positive test on the committed pass list parses, and every negative test fails to parse
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/W3cSyntaxSuiteTest.php}

#### Scenario: A BIND that rebinds an in-scope variable is refused
- GIVEN `SELECT * { ?s ?p ?o BIND(1 AS ?o) }`
- WHEN it is parsed
- THEN it fails naming `?o` and the spot of the BIND
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/QueryParserTest.php}

### Requirement: Results MUST be served in the standard media types by content negotiation (REQ-SPQ-003)

SELECT and ASK results MUST be available as `application/sparql-results+json` (default), `application/sparql-results+xml`, `text/csv` and `text/tab-separated-values`. CONSTRUCT and DESCRIBE results MUST be available as `text/turtle` (default), `application/n-triples`, `application/rdf+xml` and `application/ld+json`. Responses MUST carry `Vary: Accept`. An `Accept` header with no supported type MUST answer `406 not_acceptable` listing the supported types.

#### Scenario: CSV for a spreadsheet
- GIVEN a SELECT query sent with `Accept: text/csv`
- WHEN it runs
- THEN the response is 200 `text/csv` with a header row of the projected variables
- @e2e exclude {protocol surface; Newman}

#### Scenario: CONSTRUCT as Turtle
- GIVEN a CONSTRUCT query without an `Accept` header
- WHEN it runs
- THEN the response is `text/turtle` and parses as RDF
- @e2e exclude {protocol surface; Newman}

#### Scenario: Unsupported media type
- GIVEN a SELECT query with `Accept: image/png`
- WHEN it runs
- THEN the response is 406 `not_acceptable` with a `supported` list
- @e2e exclude {protocol surface; Newman}

### Requirement: Refusals MUST use stable codes and MUST happen before execution (REQ-SPQ-004)

A malformed query MUST answer `400 malformed_query` with `line` and `column`. An Update sent to the query endpoint MUST answer `400 malformed_query` pointing at the update endpoint. An unsupported feature MUST answer `400 unsupported_feature` naming it. A graph IRI that is not a register IRI MUST answer `400 unknown_graph`. Each refusal MUST happen after parsing and before any SQL runs. Response bodies MUST NOT contain SQL or stack traces.

#### Scenario: Parse error names the spot
- GIVEN the query `SELECT ?s WHERE { ?s ?p }`
- WHEN it is sent
- THEN the response is 400 `malformed_query` with `line: 1` and a `column`
- @e2e exclude {protocol surface; Newman}

#### Scenario: Update on the query endpoint
- GIVEN `DELETE WHERE { ?s ?p ?o }` posted to `/api/sparql`
- WHEN it is sent by an administrator
- THEN the response is 400 `malformed_query` naming `/api/sparql/update` and no SQL ran
- @e2e exclude {protocol surface; Newman and a PHPUnit assertion on the query logger}

#### Scenario: Unknown graph
- GIVEN `FROM <https://example.org/other>`
- WHEN the query is sent
- THEN the response is 400 `unknown_graph`
- @e2e exclude {protocol surface; Newman}

#### Scenario: Unsupported feature is detected before planning
- GIVEN the update `LOAD <https://example.org/data.ttl>`
- WHEN it is parsed and normalised
- THEN it is flagged `unsupported_feature` naming `LOAD`, and no planner or engine call is made
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/NormaliserTest.php}

### Requirement: Every query MUST run inside administrator-set limits (REQ-SPQ-005)

A query MUST be stopped at the timeout (default 10 s) and answer `422 query_timeout`. More triple patterns than the cap (default 32) or more unpivoted columns than the cap (default 2,000) MUST answer `422 query_too_complex` with `limit` and `actual`. A result beyond the row cap (default 10,000) or triple cap (default 100,000) MUST answer `422 result_cap_exceeded`, unless the request carries `Prefer: return=partial`, in which case the result is truncated and marked `or:truncated true`. Query text over 64 KiB MUST answer `413 query_too_large`. Anonymous requests MUST be rate limited at 30 per minute per address and authenticated requests at 240 per minute per user. A principal with more than 2 running queries MUST receive `429 too_many_requests` with `Retry-After`. The endpoint MUST carry `#[Sheddable]`.

#### Scenario: Whole-dataset scan hits the row cap
- GIVEN 50,000 visible objects and the default caps
- WHEN a user runs `SELECT * WHERE { ?s ?p ?o }`
- THEN the response is 422 `result_cap_exceeded` with `limit: 10000`
- @e2e exclude {limit behaviour; PHPUnit with a fixture}

#### Scenario: Partial result on request
- GIVEN the same query with `Prefer: return=partial`
- WHEN it runs
- THEN the response is 200 with exactly 10,000 rows and `"or:truncated": true`
- @e2e exclude {limit behaviour; PHPUnit}

#### Scenario: Too many patterns
- GIVEN a query with 40 triple patterns and a cap of 32
- WHEN it is sent
- THEN the response is 422 `query_too_complex`, `limit: 32`, `actual: 40`
- @e2e exclude {limit behaviour; PHPUnit}

#### Scenario: Anonymous rate limit
- GIVEN anonymous querying is on
- WHEN an unauthenticated client sends 31 queries within a minute
- THEN the 31st answers 429
- @e2e exclude {rate limiting; Newman}

### Requirement: Dataset restriction MUST follow FROM, the protocol parameters and the route (REQ-SPQ-006)

`default-graph-uri` and `FROM` with a register IRI MUST restrict the dataset to that register. `named-graph-uri` and `FROM NAMED` MUST make the named registers the only ones `GRAPH` iterates. A register-scoped route combined with a `FROM` of another register MUST answer `400 unknown_graph`. A register an administrator excluded MUST be absent from every dataset.

#### Scenario: FROM a register
- GIVEN registers `bag` and `vergunningen`
- WHEN a query uses `FROM <…/api/ld/bag>` on `/api/sparql`
- THEN no binding comes from `vergunningen`
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: Excluded register is gone
- GIVEN register `intern` excluded by an administrator
- WHEN a user runs `SELECT DISTINCT ?g WHERE { GRAPH ?g { ?s ?p ?o } }`
- THEN `…/api/ld/intern` is not bound
- @e2e {admin page: exclude a register, the query page no longer lists it}

### Requirement: `or:search` MUST provide full-text search through the engine's `_search` (REQ-SPQ-007)

`FILTER or:search(?s, "term")` MUST restrict the scan binding `?s` to the rows the engine's `_search` with that term returns, with the same semantics as the list endpoint. The function MUST be listed as `sd:extensionFunction` in the service description.

#### Scenario: Full-text filter
- GIVEN objects whose `omschrijving` contains "monument" and others that do not
- WHEN `SELECT ?s WHERE { ?s a ex:Pand FILTER or:search(?s, "monument") }` runs
- THEN exactly the objects `GET /api/objects/bag/pand?_search=monument` lists are bound
- @e2e exclude {engine semantics; PHPUnit differential test}
