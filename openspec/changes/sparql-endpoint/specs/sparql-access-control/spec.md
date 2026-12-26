---
status: proposed
---

# sparql-access-control Specification

## Purpose

A SPARQL query is arbitrary. The caller must still see exactly the objects and properties `GET /api/objects` would show them: register, schema, object and property level RBAC, organisation scoping, publication windows. The adapter never writes an access predicate; every scan is the engine's, so the rule is enforced inside the data access, never on the result.

## ADDED Requirements

### Requirement: Every scan MUST be executed by the engine with its own access rules (REQ-SAC-001)

Every `Scan` node of a SPARQL plan MUST be executed by the engine with the same `rbacRowPredicateSql`, organisation boundary and `_deleted` filter that the list endpoint applies, inside the scan and therefore before OPTIONAL, MINUS, EXISTS, aggregation and projection. A scan over a schema for which `callerQualifiesForAction(schema, 'read')` is false MUST be dropped at planning time. The adapter MUST NOT contain an access predicate of its own.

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
- THEN that object is absent, and present after its date passes
- @e2e exclude {engine semantics; PHPUnit with a clock}

### Requirement: Hidden properties MUST have no predicate for the caller (REQ-SAC-002)

The predicate map handed to the planner MUST be filtered per caller by `PropertyRbacHandler::couldReadProperty`, so a hidden property has no predicate: a `FILTER`, `ORDER BY`, `BIND` or predicate variable MUST NOT observe it, and an unpivot scan MUST NOT emit it. A property rule that depends on object values MUST hide the predicate for the whole schema for that caller.

#### Scenario: Hidden property is invisible to FILTER
- GIVEN property `salaris` of schema `medewerker` readable by group `hr` only
- WHEN user `jan`, not in `hr`, runs `SELECT ?s WHERE { ?s ex:salaris ?x FILTER(?x > 100000) }`
- THEN the result is empty
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: Predicate enumeration omits hidden properties
- GIVEN the same schema and user
- WHEN `jan` runs `SELECT DISTINCT ?p WHERE { ?s a ex:Medewerker ; ?p ?o }`
- THEN `ex:salaris` is not bound
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: HR sees the property
- GIVEN user `els` in group `hr`
- WHEN she runs the first query
- THEN the matching employees are returned
- @e2e exclude {engine semantics; PHPUnit}

### Requirement: Organisation scoping MUST apply as on the list endpoint (REQ-SAC-003)

Every scan MUST carry the organisation boundary of `MagicOrganizationHandler`, lifted by a `public` read rule only when `publicReadLiftsOrganisationFilter` says so.

#### Scenario: Other tenant's objects are absent
- GIVEN tenants `A` and `B` each with `Zaak` objects, and user `jan` in `A`
- WHEN `jan` runs `SELECT ?s WHERE { ?s a ex:Zaak }`
- THEN every `?s` belongs to `A`
- @e2e exclude {engine semantics; PHPUnit}

#### Scenario: Relation to another tenant stays a value
- GIVEN an `A` object relating to a `B` object
- WHEN `jan` runs `SELECT ?o WHERE { <aIri> ex:relatie ?o . ?o ?p ?x }`
- THEN the result is empty, while `SELECT ?o WHERE { <aIri> ex:relatie ?o }` returns the IRI
- @e2e exclude {engine semantics; PHPUnit}

### Requirement: Anonymous callers MUST be the `public` principal and MUST be switchable off (REQ-SAC-004)

An unauthenticated query MUST run as the `public` pseudo-group without an organisation under the `inheritFromPublic` rules of `rbac-scopes`. When `sparql.anonymous` is off, an unauthenticated query MUST answer `401 authentication_required`. A register the principal cannot see MUST answer 404 on `/api/sparql/{register}`. Update MUST always require authentication.

#### Scenario: Anonymous sees published data only
- GIVEN schema `pand` with `{"read": ["public"]}` and schema `intern` with `{"read": ["medewerkers"]}`
- WHEN an unauthenticated client runs `SELECT DISTINCT ?t WHERE { ?s a ?t }`
- THEN `ex:Pand` is present and `ex:Intern` is absent
- @e2e exclude {engine semantics; Newman}

#### Scenario: Anonymous switched off
- GIVEN `sparql.anonymous` is off
- WHEN an unauthenticated client sends any query
- THEN the response is 401 `authentication_required`
- @e2e {admin page: switch anonymous off, an incognito request to /api/sparql answers 401}

#### Scenario: Unknown register does not disclose existence
- GIVEN register `geheim` readable by administrators only
- WHEN user `jan` queries `/api/sparql/geheim`
- THEN the response is 404, identical to a register that does not exist
- @e2e exclude {protocol surface; Newman}

### Requirement: The system principal MUST be reachable from PHP only (REQ-SAC-005)

`SparqlPrincipal::system()` MUST be `@internal`, MUST let the engine run without row or property restriction, and MUST be used only by the statistics job and the embedding interface of `sparql-engine-embedding`. No controller MUST construct it.

#### Scenario: HTTP cannot obtain system
- GIVEN any request parameter or header
- WHEN a query is sent over HTTP
- THEN the principal is the session user or `public`, never system
- @e2e exclude {code structure; PHPUnit on the controller and an architecture test}

### Requirement: Writes MUST be authorised by ObjectService (REQ-SAC-006)

Every SPARQL Update write MUST pass `ObjectService`'s create, update or delete authorisation; a denial MUST answer `403 forbidden` and roll back the request. No write path MUST exist outside `ObjectService`.

#### Scenario: Update denied
- GIVEN `jan` may read but not update schema `pand`
- WHEN he posts an `INSERT DATA` on a `pand` object
- THEN the response is 403 and the object is unchanged
- @e2e exclude {write path; PHPUnit}

### Requirement: Refused queries MUST be logged without personal data (REQ-SAC-007)

Every refused or capped request MUST be logged with principal id, duration, reason and dataset. The query text MUST be logged at debug level only. Error responses MUST be static messages with a `code`.

#### Scenario: Timeout logged
- GIVEN a query that times out
- WHEN it is refused
- THEN one warning log line carries `query_timeout`, the user id and the duration, and no query text
- @e2e exclude {logging; PHPUnit}
