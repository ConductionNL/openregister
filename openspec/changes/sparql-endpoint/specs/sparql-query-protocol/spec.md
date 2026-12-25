---
status: proposed
---

# sparql-query-protocol Specification

## Purpose

Answer SPARQL 1.1 queries over register data through the SPARQL 1.1 Protocol, inside OpenRegister, on its own database. SELECT, ASK, CONSTRUCT and DESCRIBE; results in the standard media types; every refusal a stable error code; every query bounded by limits an administrator sets.

## ADDED Requirements

### Requirement: The endpoint MUST accept the three SPARQL 1.1 Protocol request forms (REQ-SPQ-001)

`GET /api/sparql` with a `query` parameter, `POST /api/sparql` with `application/x-www-form-urlencoded` and a `query` field, and `POST /api/sparql` with `Content-Type: application/sparql-query` MUST all run the same query. `default-graph-uri` and `named-graph-uri` MUST be accepted in all three forms. `/api/sparql/{register}` MUST accept the same forms over one register.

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
- THEN every binding of `?s` is an object IRI of register `bag` and none of `vergunningen`
- @e2e exclude {protocol surface; Newman}

### Requirement: The engine MUST support the SPARQL 1.1 Query subset stated in the design (REQ-SPQ-002)

The engine MUST execute SELECT, ASK, CONSTRUCT and DESCRIBE with basic graph patterns, OPTIONAL, UNION, MINUS, FILTER, BIND, VALUES, EXISTS, NOT EXISTS, subqueries, DISTINCT, REDUCED, ORDER BY, LIMIT, OFFSET, GROUP BY, HAVING, the aggregates COUNT, SUM, MIN, MAX, AVG, SAMPLE and GROUP_CONCAT, the built-in functions of design section 2.4, property paths with `/`, `^`, `|`, `?`, `!`, and `*` and `+` bounded by the path depth limit, and GRAPH, FROM and FROM NAMED over register and object IRIs. The pass list of the W3C SPARQL 1.1 Query test suite MUST be committed and MUST NOT shrink.

#### Scenario: Cross-register join with aggregation
- GIVEN register `bag` with `Pand` objects and register `vergunningen` with `Vergunning` objects relating to them
- WHEN a user runs the GGM query of design section 9.6
- THEN each row carries one `?pand` with its `?bouwjaar`, `?straat` and the count of related permits
- AND the rows are ordered by that count descending
- @e2e exclude {engine semantics; PHPUnit conformance suite tests/Unit/Service/Sparql}

#### Scenario: Transitive property path stops at the depth cap
- GIVEN a chain of 12 objects linked by `ex:parent` and a path depth limit of 8
- WHEN a user runs `SELECT ?a WHERE { <leaf> ex:parent+ ?a }`
- THEN at most 8 ancestors are returned
- AND the JSON result carries `"or:truncated": true` in its `head`
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: Numbers compare as numbers
- GIVEN objects with `bouwjaar` 999 and 1950 stored as `xsd:integer`
- WHEN a user runs `SELECT ?s WHERE { ?s ex:bouwjaar ?j FILTER(?j < 1000) }`
- THEN only the object with 999 is returned
- @e2e exclude {engine semantics; PHPUnit}

### Requirement: Results MUST be served in the standard media types by content negotiation (REQ-SPQ-003)

SELECT and ASK results MUST be available as `application/sparql-results+json` (default), `application/sparql-results+xml`, `text/csv` and `text/tab-separated-values`. CONSTRUCT and DESCRIBE results MUST be available as `text/turtle` (default), `application/n-triples`, `application/rdf+xml` and `application/ld+json`. Responses MUST carry `Vary: Accept`. An `Accept` header with no supported type MUST answer `406 not_acceptable` listing the supported types.

#### Scenario: CSV for a spreadsheet
- GIVEN a SELECT query
- WHEN it is sent with `Accept: text/csv`
- THEN the response is 200 with `Content-Type: text/csv` and a header row of the projected variables
- @e2e exclude {protocol surface; Newman}

#### Scenario: CONSTRUCT as Turtle
- GIVEN a CONSTRUCT query
- WHEN it is sent without an `Accept` header
- THEN the response is `text/turtle` and parses as RDF
- @e2e exclude {protocol surface; Newman}

#### Scenario: Unsupported media type
- GIVEN a SELECT query
- WHEN it is sent with `Accept: image/png`
- THEN the response is 406 with `code: not_acceptable` and a `supported` list
- @e2e exclude {protocol surface; Newman}

### Requirement: Refusals MUST use stable codes and MUST happen before execution (REQ-SPQ-004)

A malformed query MUST answer `400 malformed_query` with `line` and `column`. An Update request MUST answer `400 read_only`. A `SERVICE` clause or another unsupported feature MUST answer `400 unsupported_feature` naming the feature. A graph IRI that is neither a register nor an object IRI MUST answer `400 unknown_graph`. Each refusal MUST happen after parsing and before any SQL runs. Response bodies MUST NOT contain SQL or stack traces.

#### Scenario: Parse error names the spot
- GIVEN the query `SELECT ?s WHERE { ?s ?p }`
- WHEN it is sent
- THEN the response is 400 with `code: malformed_query`, `line: 1` and a `column`
- @e2e exclude {protocol surface; Newman}

#### Scenario: Update is refused before anything runs
- GIVEN the query `DELETE WHERE { ?s ?p ?o }`
- WHEN it is sent by an administrator
- THEN the response is 400 with `code: read_only`
- AND no SQL statement was executed
- @e2e exclude {protocol surface; Newman and a PHPUnit assertion on the query logger}

#### Scenario: SERVICE is refused
- GIVEN a query containing `SERVICE <https://query.wikidata.org/sparql> { ?s ?p ?o }`
- WHEN it is sent
- THEN the response is 400 with `code: unsupported_feature` and `feature: SERVICE`
- AND no outbound HTTP request was made
- @e2e exclude {protocol surface; Newman}

### Requirement: Every query MUST run inside administrator-set limits (REQ-SPQ-005)

A query MUST be stopped at the timeout (default 10 s) and answer `422 query_timeout`. A query with more triple patterns than the pattern cap (default 32) MUST answer `422 query_too_complex` with `limit` and `actual`. A result beyond the row cap (default 10,000 rows) or triple cap (default 100,000 triples) MUST answer `422 result_cap_exceeded`, unless the request carries `Prefer: return=partial`, in which case the result is truncated and marked `or:truncated true`. Query text over 64 KiB MUST answer `413 query_too_large`. Anonymous requests MUST be rate limited at 30 per minute per address and authenticated requests at 240 per minute per user. A principal with more than 2 running queries MUST receive `429 too_many_requests` with `Retry-After`. The endpoint MUST carry `#[Sheddable]`.

#### Scenario: Whole-dataset scan hits the row cap
- GIVEN a dataset of 50,000 visible triples and the default caps
- WHEN a user runs `SELECT * WHERE { ?s ?p ?o }`
- THEN the response is 422 with `code: result_cap_exceeded` and `limit: 10000`
- @e2e exclude {limit behaviour; PHPUnit with a fixture}

#### Scenario: Partial result on request
- GIVEN the same query with `Prefer: return=partial`
- WHEN it is sent
- THEN the response is 200 with exactly 10,000 rows and `"or:truncated": true` in `head`
- @e2e exclude {limit behaviour; PHPUnit}

#### Scenario: Too many patterns
- GIVEN a query with 40 triple patterns and a cap of 32
- WHEN it is sent
- THEN the response is 422 with `code: query_too_complex`, `limit: 32`, `actual: 40`
- @e2e exclude {limit behaviour; PHPUnit}

#### Scenario: Anonymous rate limit
- GIVEN anonymous querying is on
- WHEN an unauthenticated client sends 31 queries within a minute
- THEN the 31st answers 429
- @e2e exclude {rate limiting; Newman}

### Requirement: Query form parameters MUST honour the dataset restriction (REQ-SPQ-006)

`default-graph-uri` and `FROM` with a register IRI MUST restrict the dataset to that register. `named-graph-uri` and `FROM NAMED` with an object IRI MUST make that object's graph the only named graph. The combination of a register-scoped route and a `FROM` of another register MUST answer `400 unknown_graph`.

#### Scenario: FROM a register
- GIVEN registers `bag` and `vergunningen`
- WHEN a query uses `FROM <…/api/contexts/bag>` on `/api/sparql`
- THEN no binding comes from `vergunningen`
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: GRAPH names the object
- GIVEN object `550e8400` in register `bag`
- WHEN a user runs `SELECT ?g WHERE { GRAPH ?g { <…/550e8400> ?p ?o } }`
- THEN every `?g` equals the object IRI
- @e2e exclude {engine semantics; PHPUnit}
