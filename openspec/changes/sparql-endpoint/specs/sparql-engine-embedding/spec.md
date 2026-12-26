---
status: proposed
---

# sparql-engine-embedding Specification

## Purpose

Other OpenRegister code, first of all `shacl-validation`, runs SPARQL without HTTP: a constraint query against a focus node, including an object that is not saved yet, as the system principal. This capability is the PHP contract of the adapter.

## ADDED Requirements

### Requirement: The adapter MUST be available through a DI interface with pre-bound variables (REQ-SEE-001)

`OCA\OpenRegister\Service\Sparql\SparqlQueryServiceInterface` MUST offer `ask`, `select` and `construct`, each taking the query text, a `SparqlDataset`, a `SparqlPrincipal` and optional `SparqlBindings`. Pre-bound variables MUST be injected as a `VALUES` clause on the outer group so `$this`, `$value`, `$currentShape` and `$shapesGraph` of SHACL-SPARQL work unchanged. The interface MUST apply the same limits as the HTTP endpoint and MUST throw a typed `SparqlLimitException` when one trips.

#### Scenario: Constraint with $this
- GIVEN a focus node `<iri>` and the query `ASK { $this ex:einddatum ?e ; ex:startdatum ?s FILTER(?e < ?s) }`
- WHEN `ask` is called with `$this` bound to `<iri>`
- THEN the answer is `true` exactly when that object's end date precedes its start date
- @e2e exclude {PHP interface; PHPUnit tests/Unit/Service/Sparql/EmbeddingTest}

#### Scenario: Limit trips fail closed
- GIVEN a constraint query with 40 patterns and a cap of 32
- WHEN `ask` is called
- THEN `SparqlLimitException` with code `query_too_complex` is thrown and no boolean is returned
- @e2e exclude {PHP interface; PHPUnit}

### Requirement: A dataset MUST accept a candidate object so unsaved state can be queried (REQ-SEE-002)

`SparqlDataset::withCandidate(array $object, Schema $schema, Register $register, string $thingIri)` MUST make the engine treat the candidate as the row of that thing IRI for one query, replacing the stored row if one exists, through an inline candidate row on the `Scan` node. One candidate per query; a bulk save validates per object.

#### Scenario: Validate before save
- GIVEN an existing object `<iri>` with `status "open"` and an incoming update to `status "closed"` without an `einddatum`
- WHEN `ask` runs `ASK { $this ex:status "closed" FILTER NOT EXISTS { $this ex:einddatum ?d } }` with the update as candidate
- THEN the answer is `true` and the stored object still says `open`
- @e2e exclude {PHP interface; PHPUnit}

#### Scenario: Candidate for a new object
- GIVEN no object at `<newIri>`
- WHEN a candidate for `<newIri>` is given and `ASK { $this a ex:Pand }` runs
- THEN the answer is `true`
- @e2e exclude {PHP interface; PHPUnit}

### Requirement: A dataset MUST be restrictable to things, a register or a neighbourhood (REQ-SEE-003)

`SparqlDataset::ofThings(string ...$iris)`, `::ofRegister(Register $register)` and `::reachableFrom(string $iri, int $hops = 2)` MUST restrict the scans the plan runs. `reachableFrom` MUST follow relation columns in both directions up to `$hops`.

#### Scenario: Neighbourhood of two hops
- GIVEN objects A relates to B relates to C relates to D
- WHEN a dataset `reachableFrom(A, 2)` is queried with `SELECT ?s WHERE { ?s ?p ?o }`
- THEN A, B and C appear and D does not
- @e2e exclude {PHP interface; PHPUnit}

### Requirement: The system principal MUST be constructible only by internal callers (REQ-SEE-004)

`SparqlPrincipal::system()` MUST be marked `@internal`, MUST run scans without row or property restriction, and MUST be used by the statistics job and validation only. `SparqlPrincipal::forUser(IUser)` and `::public()` MUST be the principals every other caller uses.

#### Scenario: Validation sees hidden properties
- GIVEN a property `salaris` the writer may not read and a constraint on it
- WHEN validation runs as `system()`
- THEN the constraint evaluates against the real value
- @e2e exclude {PHP interface; PHPUnit}

### Requirement: SHACL helpers MUST render paths and prefixes (REQ-SEE-005)

`SparqlPath::fromShacl(array $path)` MUST render `sh:inversePath`, `sh:alternativePath`, `sh:zeroOrMorePath`, `sh:oneOrMorePath`, `sh:zeroOrOnePath` and sequence lists as SPARQL property path syntax for `$PATH` substitution. `SparqlPrefixes::fromShacl(array $declare)` MUST render `sh:declare` entries as `PREFIX` lines.

#### Scenario: Path rendered
- GIVEN the SHACL path `[ sh:inversePath ex:parent ]`
- WHEN it is rendered
- THEN the result is `^ex:parent`
- @e2e exclude {PHP helper; PHPUnit}
