---
status: proposed
---

# sparql-access-control Specification

## Purpose

A SPARQL query is arbitrary. The engine must still show a caller exactly the objects and properties `GET /api/objects` would show them: register, schema, object and property level RBAC, organisation scoping, publication windows. The rule is enforced before the algebra, never on the result.

## ADDED Requirements

### Requirement: The engine MUST join every triple pattern to the caller's visible-graph relation before any other operator (REQ-SAC-001)

For each request the engine MUST build the visible-graph relation from `MagicAccessPredicateInterface::rbacRowPredicateSql(schema, register)` and the organisation boundary of every (register, schema) pair in the dataset for which `callerQualifiesForAction(schema, 'read')` holds, excluding deleted rows. Every triple pattern MUST be restricted to graphs in that relation before OPTIONAL, MINUS, EXISTS, aggregation or projection applies. The predicate SQL MUST be the list endpoint's own, not a copy.

#### Scenario: SPARQL and the list endpoint agree
- GIVEN any principal and any schema
- WHEN `SELECT ?s WHERE { ?s a <schemaType> }` is compared with the IRIs of `GET /api/objects/{register}/{schema}` for that principal
- THEN the two sets are equal
- @e2e exclude {differential property test; PHPUnit tests/Unit/Service/Sparql/VisibilityDifferentialTest}

#### Scenario: COUNT does not leak invisible rows
- GIVEN schema `zaken` with 100 objects of which user `jan` may read 10
- WHEN `jan` runs `SELECT (COUNT(?s) AS ?n) WHERE { ?s a ex:Zaak }`
- THEN `?n` is 10
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: ASK does not leak
- GIVEN an object `jan` may not read
- WHEN `jan` runs `ASK { <iri> ?p ?o }`
- THEN the answer is `false`
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: Publication window applies
- GIVEN schema `besluiten` with `{"read": [{"group": "public", "match": {"publicatieDatum": {"$lte": "$now"}}}]}` and one object dated next week
- WHEN an anonymous client runs `SELECT ?s WHERE { ?s a ex:Besluit }`
- THEN that object is absent
- AND after its date passes it is present
- @e2e exclude {engine semantics; PHPUnit with a clock}

### Requirement: Hidden properties MUST be excluded as predicates per schema and caller (REQ-SAC-002)

For every (schema, caller) the engine MUST compute the predicate IRIs of properties for which `PropertyRbacHandler::couldReadProperty` is false and MUST exclude quads with those predicates in that schema from every triple pattern. A `FILTER`, `ORDER BY`, `BIND` or predicate variable MUST NOT observe a hidden predicate. A property rule that depends on object values MUST hide the predicate for the whole schema for that caller.

#### Scenario: Hidden property is invisible to FILTER
- GIVEN property `salaris` of schema `medewerker` is readable by group `hr` only
- WHEN user `jan`, not in `hr`, runs `SELECT ?s WHERE { ?s ex:salaris ?x FILTER(?x > 100000) }`
- THEN the result is empty
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: Predicate enumeration omits hidden properties
- GIVEN the same schema and user
- WHEN `jan` runs `SELECT DISTINCT ?p WHERE { ?s a ex:Medewerker ; ?p ?o }`
- THEN `ex:salaris` is not among the bindings
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: HR sees the property
- GIVEN user `els` in group `hr`
- WHEN she runs the first query
- THEN the matching employees are returned
- @e2e exclude {engine semantics; PHPUnit}

### Requirement: Organisation scoping MUST apply as on the list endpoint (REQ-SAC-003)

The visible-graph relation MUST include the organisation boundary predicate of `MagicOrganizationHandler`, and the `public` read rule MUST lift it only when `publicReadLiftsOrganisationFilter` says so.

#### Scenario: Other tenant's objects are absent
- GIVEN tenants `A` and `B` each with `Zaak` objects, and user `jan` in `A`
- WHEN `jan` runs `SELECT ?s WHERE { ?s a ex:Zaak }`
- THEN every `?s` belongs to `A`
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: Relation to another tenant stays a string
- GIVEN an `A` object relating to a `B` object
- WHEN `jan` runs `SELECT ?o WHERE { <aIri> ex:relatie ?o . ?o ?p ?x }`
- THEN the result is empty, while `SELECT ?o WHERE { <aIri> ex:relatie ?o }` returns the IRI
- @e2e exclude {engine semantics; PHPUnit}

### Requirement: Anonymous callers MUST be the `public` principal and MUST be switchable off (REQ-SAC-004)

An unauthenticated request MUST run as the `public` pseudo-group without an organisation, under the `inheritFromPublic` rules of `rbac-scopes`. When the administrator switch `sparql.anonymous` is off, an unauthenticated request MUST answer `401 authentication_required`. A register that the principal cannot see at all MUST answer 404 on `/api/sparql/{register}`.

#### Scenario: Anonymous sees published data only
- GIVEN schema `pand` with `{"read": ["public"]}` and schema `intern` with `{"read": ["medewerkers"]}`
- WHEN an unauthenticated client runs `SELECT DISTINCT ?t WHERE { ?s a ?t }`
- THEN `ex:Pand` is present and `ex:Intern` is absent
- @e2e exclude {engine semantics; Newman}

#### Scenario: Anonymous switched off
- GIVEN `sparql.anonymous` is off
- WHEN an unauthenticated client sends any query
- THEN the response is 401 with `code: authentication_required`
- @e2e {admin page: switch anonymous off, an incognito request to /api/sparql answers 401}

#### Scenario: Unknown register does not disclose existence
- GIVEN register `geheim` readable by nobody but administrators
- WHEN user `jan` queries `/api/sparql/geheim`
- THEN the response is 404, identical to a register that does not exist
- @e2e exclude {protocol surface; Newman}

### Requirement: The system principal MUST be reachable from PHP only (REQ-SAC-005)

`SparqlPrincipal::system()` MUST bypass the visible-graph relation and predicate exclusion. No controller MUST be able to construct it; it MUST be available only to the reindex job, the statistics job and the embedding interface of `sparql-engine-embedding`.

#### Scenario: HTTP cannot obtain system
- GIVEN any request parameter or header
- WHEN a query is sent over HTTP
- THEN the principal is the session user or `public`, never system
- @e2e exclude {code structure; PHPUnit on the controller and a static check that the factory is `@internal`}

### Requirement: Refused queries MUST be logged without personal data (REQ-SAC-006)

Every refused or capped query MUST be logged with principal id, duration, reason and dataset. The query text MUST be logged at debug level only. Error responses MUST be static messages with a `code`.

#### Scenario: Timeout logged
- GIVEN a query that times out
- WHEN it is refused
- THEN one log line at warning level carries `query_timeout`, the user id and the duration, and no query text
- @e2e exclude {logging; PHPUnit}
