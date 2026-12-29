---
status: proposed
---

# sparql-update Specification

## Purpose

SPARQL 1.1 Update writes register data the only way anything writes it: through `ObjectService`, so RBAC, JSON Schema and SHACL validation, audit, relations and events apply unchanged. A graph is a register; triples grouped by subject become object creates, updates and deletes. Everything a mapping cannot express is refused before any write.

## ADDED Requirements

### Requirement: The update endpoint MUST be authenticated, rate limited and CSRF-protected (REQ-SPU-001)

`POST /api/sparql/update` MUST accept `application/sparql-update` and form `update=…` with `using-graph-uri` and `using-named-graph-uri` as register IRIs. It MUST require an authenticated user (anonymous answers `401 authentication_required`), MUST carry `#[UserRateLimit(limit: 60, period: 60)]` and `#[Sheddable]`, and MUST NOT carry `#[NoCSRFRequired]`. Browser callers send `requesttoken`; machine callers authenticate with an app password.

#### Scenario: Anonymous update refused
- GIVEN anonymous querying is on
- WHEN an unauthenticated client posts `INSERT DATA { … }`
- THEN the response is 401 and nothing is written
- @e2e exclude {protocol surface; Newman}

#### Scenario: Browser update with token
- GIVEN user `jan` on the query page
- WHEN he runs an `INSERT DATA` and confirms
- THEN the request carries `requesttoken` and succeeds
- @e2e {sparql-page.spec.ts: run an update}

#### Scenario: Each update operation becomes its own node
- GIVEN a request with `INSERT DATA`, `DELETE DATA`, `DELETE { } INSERT { } WHERE { }`, `LOAD <https://example.org/data.ttl>` and `CLEAR GRAPH ex:g`, separated by `;`
- WHEN it is parsed
- THEN it yields InsertData, DeleteData, Modify, Load and Clear in that order
- @e2e exclude {parser unit; PHPUnit tests/Unit/Service/Sparql/Parser/PathAndUpdateParserTest.php}

### Requirement: Triples MUST map onto objects of the named register (REQ-SPU-002)

Inside `GRAPH </api/ld/{register}>` the adapter MUST group triples by subject and classify each subject: an existing thing IRI of the register is an update; a thing IRI in this instance's IRI space not yet present is a create with that uuid; a blank node with an `rdf:type` mapping to a schema of the register is a create with a minted IRI; a skolem IRI or a blank node that is the object of a nested-object property is a nested node of its parent; anything else is refused `foreign_subject`. Predicates MUST map through the predicate map; object terms MUST convert to the property's JSON type; the result MUST be a JSON patch handed to `ObjectService::saveObject`.

#### Scenario: Insert creates an object
- GIVEN register `bag` with schema `pand` typed `ggm:Pand`
- WHEN `jan` posts `INSERT DATA { GRAPH </api/ld/bag> { _:p a ggm:Pand ; ggm:bouwjaar 1950 } }`
- THEN one `pand` object exists with `bouwjaar: 1950`
- AND the response body lists its thing IRI under `created`
- AND `GET /api/objects/bag/pand/{uuid}` returns it
- @e2e exclude {write path; PHPUnit and Newman}

#### Scenario: Insert updates an existing object
- GIVEN object `<iri>` with `bouwjaar: 1950`
- WHEN `jan` posts `INSERT DATA { GRAPH </api/ld/bag> { <iri> ggm:bouwjaar 1951 } }`
- THEN the object's `bouwjaar` is 1951 and its audit trail shows one update by `jan`
- @e2e exclude {write path; PHPUnit}

#### Scenario: Nested node through a blank node
- GIVEN schema `pand` with nested-object property `adres` holding `straat`
- WHEN `jan` inserts `<iri> ggm:heeftAdres _:a . _:a ggm:straatnaam "Kerkstraat"`
- THEN the object's `adres.straat` is `Kerkstraat`
- @e2e exclude {write path; PHPUnit}

#### Scenario: Delete data removes a value
- GIVEN object `<iri>` with `tags: ["a", "b"]`
- WHEN `jan` posts `DELETE DATA { GRAPH </api/ld/bag> { <iri> ex:tags "a" } }`
- THEN `tags` is `["b"]`
- @e2e exclude {write path; PHPUnit}

### Requirement: Every write MUST go through ObjectService in one transaction per request (REQ-SPU-003)

The adapter MUST NOT write a magic table. Each request MUST run in one database transaction; the first refusal, RBAC denial or validation failure MUST roll back every operation of the request. `DELETE/INSERT WHERE` MUST evaluate its WHERE through the query adapter as the caller and apply the templates per solution.

#### Scenario: SHACL failure rolls back the request
- GIVEN an `INSERT DATA` touching objects A and B where B violates a SHACL shape
- WHEN it is posted
- THEN the response is 422 `validation_failed` with the report under `errors`
- AND A is unchanged
- @e2e exclude {write path; PHPUnit}

#### Scenario: RBAC denial
- GIVEN `jan` may read but not update schema `pand`
- WHEN he posts an `INSERT DATA` on a `pand` object
- THEN the response is 403 `forbidden` and the object is unchanged
- @e2e exclude {write path; PHPUnit}

#### Scenario: Modify with WHERE
- GIVEN three `pand` objects with `status "concept"`
- WHEN `jan` posts `WITH </api/ld/bag> DELETE { ?s ex:status "concept" } INSERT { ?s ex:status "definitief" } WHERE { ?s ex:status "concept" }`
- THEN the three objects have `status "definitief"` and the body lists three IRIs under `updated`
- @e2e exclude {write path; PHPUnit}

### Requirement: Unmappable operations MUST be refused before any write (REQ-SPU-004)

The adapter MUST refuse with 400 and a stable code: `unknown_predicate`, `metadata_readonly`, `type_change_refused`, `type_required`, `schema_not_in_register`, `foreign_subject`, `datatype_mismatch`, `graph_required`, `cross_graph_subject`, `too_many_objects` (over 500 objects), `graph_is_register` (`DROP` or `CLEAR` of a thing IRI), `bulk_clear_refused` (`DROP`, `CLEAR`, `CLEAR ALL`, `DROP ALL` of a register), `register_creation_refused` (`CREATE GRAPH`), `unsupported_feature` (`LOAD`, `COPY`, `MOVE`, `ADD`). Every refusal MUST name the subject or graph IRI in the detail.

#### Scenario: Insert without a graph
- GIVEN `INSERT DATA { <iri> ex:p "x" }`
- WHEN it is posted
- THEN the response is 400 `graph_required`
- @e2e exclude {write path; PHPUnit}

#### Scenario: Type change refused
- GIVEN object `<iri>` of schema `pand`
- WHEN `jan` inserts `<iri> a ggm:Adres`
- THEN the response is 400 `type_change_refused` naming `<iri>`
- @e2e exclude {write path; PHPUnit}

#### Scenario: Register-wide clear refused
- GIVEN `CLEAR GRAPH </api/ld/bag>`
- WHEN an administrator posts it
- THEN the response is 400 `bulk_clear_refused` and no object is deleted
- @e2e exclude {write path; PHPUnit}

#### Scenario: Metadata is read-only
- GIVEN `INSERT DATA { GRAPH </api/ld/bag> { <iri> or:created "2020-01-01T00:00:00Z"^^xsd:dateTime } }`
- WHEN it is posted
- THEN the response is 400 `metadata_readonly`
- @e2e exclude {write path; PHPUnit}

### Requirement: The outcome MUST name every object touched (REQ-SPU-005)

On success the response MUST be 200 `application/json` with `created`, `updated` and `deleted` lists of thing IRIs, or 204 under `Prefer: return=minimal`.

#### Scenario: Minted IRIs are reported
- GIVEN an `INSERT DATA` with two blank-node subjects
- WHEN it succeeds
- THEN `created` holds two thing IRIs
- @e2e exclude {protocol surface; Newman}
