---
status: proposed
---

# sparql-service-description Specification

## Purpose

A client that finds the endpoint must be able to learn what it speaks, what data it holds and how big that data is: a SPARQL 1.1 Service Description at the endpoint, and a VoID plus DCAT description per register. Both answer for the principal that asks, so nothing is disclosed that the principal could not query.

## ADDED Requirements

### Requirement: GET on the endpoint without a query MUST return a SPARQL 1.1 Service Description (REQ-SSD-001)

`GET /api/sparql` without `query` MUST return an `sd:Service` with `sd:endpoint`, `sd:supportedLanguage sd:SPARQL11Query`, one `sd:resultFormat` per supported media type, `sd:defaultDataset` listing one `sd:namedGraph` per register the principal may see (with `sd:name` the register IRI), `or:indexState` and `or:limits`. It MUST be served as `text/turtle` by default and as `application/ld+json` and `application/rdf+xml` on request, with `Vary: Accept` and an `ETag`.

#### Scenario: Service description lists visible registers
- GIVEN registers `bag` (public) and `intern` (staff only)
- WHEN an unauthenticated client sends `GET /api/sparql` with `Accept: text/turtle`
- THEN the body is an `sd:Service` whose default dataset names `bag` and not `intern`
- @e2e exclude {protocol surface; Newman}

#### Scenario: Limits are advertised
- GIVEN a timeout of 10 s and a row cap of 10,000
- WHEN the service description is fetched
- THEN it carries `or:limits [ or:timeoutSeconds 10 ; or:maxRows 10000 ; or:maxPatterns 32 ]`
- @e2e exclude {protocol surface; Newman}

#### Scenario: Rebuilding state is visible
- GIVEN at least one stale graph
- WHEN the service description is fetched
- THEN `or:indexState "rebuilding"` is present
- @e2e exclude {protocol surface; PHPUnit}

### Requirement: The VoID document MUST describe each visible register as a dataset and the endpoint as a data service (REQ-SSD-002)

`GET /api/sparql/void` MUST return, per register the principal may see, a resource typed `void:Dataset` and `dcat:Dataset` with `dcterms:title`, `dcterms:description`, `dcterms:modified`, `void:sparqlEndpoint`, `void:uriSpace`, `void:vocabulary` per vocabulary namespace in its contexts, `void:triples`, `void:entities`, `void:classes`, `void:properties`, one `void:classPartition` per schema and one `void:propertyPartition` per predicate. It MUST return one `dcat:DataService` with `dcat:endpointURL`, `dcat:endpointDescription`, `dcat:servesDataset` for each dataset and `dcterms:conformsTo <https://www.w3.org/TR/sparql11-protocol/>`.

#### Scenario: Dataset per register
- GIVEN register `bag` with schemas `pand` and `adres`
- WHEN the VoID document is fetched
- THEN it holds one `void:Dataset` for `bag` with two `void:classPartition` entries
- AND a `dcat:DataService` that `dcat:servesDataset` it
- @e2e exclude {protocol surface; Newman}

#### Scenario: DCAT harvester reads the endpoint
- GIVEN the VoID document
- WHEN it is parsed by an RDF parser
- THEN the `dcat:DataService` has an absolute `dcat:endpointURL` equal to `/api/sparql` on this instance
- @e2e exclude {protocol surface; Newman}

### Requirement: Counts MUST be computed per fixed principal, never per user (REQ-SSD-003)

A nightly job MUST compute the VoID counts twice, as the `public` principal and as an administrator. An unauthenticated client MUST receive the public counts. An administrator MUST receive the administrator counts. Every other principal MUST receive the public counts with `or:countsFor "public"`. `dcterms:modified` MUST carry the time of the last computation.

#### Scenario: Public counts for a staff user
- GIVEN user `jan` who may read more than the public
- WHEN he fetches the VoID document
- THEN the counts equal those of an unauthenticated fetch
- AND `or:countsFor "public"` is present
- @e2e exclude {protocol surface; PHPUnit}

#### Scenario: Counts do not reveal unpublished data
- GIVEN 100 objects of which 10 are published
- WHEN an unauthenticated client fetches the VoID document
- THEN `void:entities` of the schema's partition is 10
- @e2e exclude {protocol surface; PHPUnit}
