---
status: proposed
---

# sparql-triple-index Specification

## Purpose

The triple index is the RDF form of every indexed object, stored as quads in OpenRegister's own database, written in the object's transaction and rebuildable from the objects. It is what the SPARQL engine queries. No external store is involved.

## ADDED Requirements

### Requirement: Every indexed object MUST be one named graph derived from its JSON-LD view (REQ-STI-001)

For every object in a non-excluded register the index MUST hold the quads of the JSON-LD 1.1 "deserialise to RDF" algorithm applied to the object's JSON-LD view rendered with every property visible, in the named graph whose IRI is the object IRI. Subject IRI and `rdf:type` MUST equal the `@id` and `@type` of `json-ld-output`; predicates MUST be the term IRIs of the derived `@context`. Nested objects MUST be skolem IRIs `<objectIRI>#/<json-pointer>`. Relation properties MUST hold the related object's IRI. Metadata MUST be limited to `or:register`, `or:schema`, `or:urn`, `or:version`, `or:created`, `or:updated`, `or:name` and `or:description`. Encrypted properties, write-only properties, file contents and properties marked `x-openregister-sparql: false` MUST NOT be indexed.

#### Scenario: Object becomes a graph
- GIVEN schema `persoon` mapped to Schema.org with properties `name` and `birthDate` (format `date`)
- WHEN an object `{ "name": "Mara", "birthDate": "1990-04-01" }` is created
- THEN the index holds `<iri> rdf:type schema:Person`, `<iri> schema:name "Mara"` and `<iri> schema:birthDate "1990-04-01"^^xsd:date` in graph `<iri>`
- @e2e exclude {storage behaviour; PHPUnit tests/Unit/Service/Sparql/TripleExtractorTest}

#### Scenario: Nested object gets a skolem IRI
- GIVEN an object with a nested `adres` object holding `straat`
- WHEN it is indexed
- THEN the index holds `<iri> ex:adres <iri#/adres>` and `<iri#/adres> ex:straat "Kerkstraat"`
- @e2e exclude {storage behaviour; PHPUnit}

#### Scenario: Owner never enters the index
- GIVEN any object
- WHEN it is indexed
- THEN no quad with predicate `or:owner` or `or:groups` exists for it
- @e2e exclude {storage behaviour; PHPUnit}

#### Scenario: Encrypted property is skipped
- GIVEN a schema whose property `bsn` is encrypted
- WHEN an object with `bsn` is indexed
- THEN no quad with the `bsn` predicate exists for it
- @e2e exclude {storage behaviour; PHPUnit}

### Requirement: The index MUST be written in the object's own transaction (REQ-STI-002)

Create, update, delete and soft delete of an object MUST replace that object's graph in the same database transaction as the magic row write. A failure to write the index MUST roll back the object write. A query issued after the write returns MUST see the new graph.

#### Scenario: Read your writes
- GIVEN a user creates an object through `POST /api/objects/bag/pand`
- WHEN they immediately run `ASK { <newIri> ?p ?o }`
- THEN the answer is `true`
- @e2e exclude {write path; PHPUnit integration test}

#### Scenario: Deleted object leaves the index
- GIVEN an indexed object
- WHEN it is deleted
- THEN `ASK { GRAPH <iri> { ?s ?p ?o } }` answers `false`
- @e2e exclude {write path; PHPUnit}

#### Scenario: Index failure rolls back
- GIVEN the index table is unwritable
- WHEN an object is created
- THEN the request fails with a generic 500 and the object does not exist
- @e2e exclude {fault injection; PHPUnit}

### Requirement: Bulk writes MAY defer indexing and MUST say so (REQ-STI-003)

A bulk save session MUST batch index writes in multi-row inserts. A bulk caller MAY pass `_sparql_index: 'defer'`; then the written graphs MUST be marked `stale` and a background job MUST bring them current in chunks of at most 500 objects. While any graph is stale the service description MUST report `or:indexState "rebuilding"`.

#### Scenario: Deferred bulk import
- GIVEN a bulk import of 20,000 objects with `_sparql_index: 'defer'`
- WHEN the import finishes
- THEN the graphs are marked `stale` and the service description says `rebuilding`
- AND after the background job runs every graph is `current`
- @e2e exclude {background job; PHPUnit}

### Requirement: Schema and mapping changes MUST invalidate the affected graphs (REQ-STI-004)

A change to a schema's `jsonld` mapping, a property rename or removal, a change of `x-openregister-sparql`, or a change of the object IRI rule MUST mark every graph of the affected schema `stale` and queue the reindex job.

#### Scenario: Vocabulary mapping changed
- GIVEN schema `persoon` with 1,000 indexed objects
- WHEN its `jsonld.properties.name` changes from a fragment term to `https://schema.org/name`
- THEN all 1,000 graphs are marked `stale`
- AND after the job runs `schema:name` is the predicate in every graph
- @e2e exclude {background job; PHPUnit}

### Requirement: Administrators MUST be able to exclude registers and rebuild the index (REQ-STI-005)

An administrator MUST be able to exclude a register from the index; exclusion MUST remove its quads. `occ openregister:sparql:reindex` with optional `--register`, `--schema` and `--only-stale` MUST rebuild in resumable chunks and print progress. The admin page MUST offer the same rebuild as a queued job and MUST show per register the count of current, stale and excluded graphs.

#### Scenario: Register excluded
- GIVEN register `intern` is indexed
- WHEN the administrator excludes it
- THEN no quad with its `register_id` remains
- AND the service description no longer lists it
- @e2e {admin page: exclude a register, see its graph count drop to zero}

#### Scenario: Reindex resumes
- GIVEN a reindex interrupted after 3 of 10 chunks
- WHEN it is started again with `--only-stale`
- THEN it processes only the remaining stale graphs
- @e2e exclude {occ command; PHPUnit}

### Requirement: Index storage MUST be bounded by stated sizes and indexed for every pattern order (REQ-STI-006)

The quad table MUST carry composite indexes in the orders SPO, POS, OSP and PSO over term hashes, each with a `register_id`-leading variant, and a graph index. Typed shadow columns `o_num` and `o_dt` MUST be filled for numeric, boolean and temporal literals. The admin page MUST show the table's row count and approximate size.

#### Scenario: Numeric shadow present
- GIVEN an object with `bouwjaar: 1950`
- WHEN it is indexed
- THEN the quad's `o_num` is `1950` and `o_datatype` is `xsd:integer`
- @e2e exclude {storage behaviour; PHPUnit}
