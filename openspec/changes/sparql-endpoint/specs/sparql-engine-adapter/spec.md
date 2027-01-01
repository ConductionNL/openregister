---
status: proposed
---

# sparql-engine-adapter Specification

## Purpose

SPARQL is an adapter over the magic engine. The engine owns the data and the access rules; the adapter compiles SPARQL into a plan the engine runs over the per-register magic tables. Where the engine cannot express a SPARQL pattern, the engine is extended. This capability states the seven extensions and the adapter's use of them. No index, no copy of the data, no SQL written outside the engine.

## ADDED Requirements

### Requirement: Every schema MUST expose a predicate map derived from its JSON-LD context (REQ-SEA-001)

`PredicateMapBuilder::forSchema(Register, Schema)` (the register names the context the IRIs come from) MUST return a `PredicateMap` that maps each predicate IRI to the property it stands for (a column or a JSON pointer) and back, derived from `JsonLdContextService` so that the SPARQL predicate of a property equals its JSON-LD term IRI. `rdf:type` MUST map to the schema's `@type`. Metadata MUST be limited to `or:register`, `or:schema`, `or:urn`, `or:version`, `or:created`, `or:updated`, `or:name` and `or:description`. Encrypted properties, write-only properties and properties marked `x-openregister-sparql: false` MUST have no predicate. Literals MUST be typed from the column type and JSON Schema format (`integer` to `xsd:integer`, `number` to `xsd:decimal`, `boolean` to `xsd:boolean`, `format: date` to `xsd:date`, `format: date-time` to `xsd:dateTime`, `format: uri` to an IRI, relations to the thing IRI, `i18n` to one `rdf:langString` per language, else `xsd:string`).

#### Scenario: Schema.org mapped property
- GIVEN schema `persoon` with `jsonld.properties.name = https://schema.org/name`
- WHEN the predicate map is built
- THEN `https://schema.org/name` maps to column `name` and back
- @e2e exclude {engine unit; PHPUnit tests/Unit/Db/MagicMapper/PredicateMapTest}

#### Scenario: Owner has no predicate
- GIVEN any schema
- WHEN the predicate map is built
- THEN no predicate maps to `_owner`, `_groups` or `_authorization`
- @e2e exclude {engine unit; PHPUnit}

#### Scenario: Typed literal
- GIVEN property `bouwjaar` of type `integer` with value 1950
- WHEN the term is rendered
- THEN it is `"1950"^^xsd:integer`
- @e2e exclude {engine unit; PHPUnit}

### Requirement: The engine MUST resolve thing, skolem and register IRIs (REQ-SEA-002)

`IriResolver` MUST turn a thing IRI into `(register, schema, uuid)` and back under the `rdf-serialisation` rule (the `json-ld-output` `@id` rule until it lands), a skolem IRI `{doc}#this/{json-pointer}` (one `#`, the pointer without its leading slash) into that row and pointer, and `/api/ld/{register}` into a register. No other class MUST parse IRIs.

#### Scenario: Skolem resolves to a nested node
- GIVEN object `<iri>` with nested `adres`
- WHEN `{doc}#this/adres` is resolved
- THEN the result is the row of `{doc}#this` and pointer `/adres`
- @e2e exclude {engine unit; PHPUnit}

### Requirement: The engine MUST execute a query plan with join steps as one statement with its access rules on every scan (REQ-SEA-003)

`MagicMapper::executePlan(MagicQueryPlan)` MUST accept a tree of `Scan`, `Join`, `LeftJoin`, `Union`, `Minus`, `Filter`, `Extend`, `Values`, `Project`, `Sort`, `Slice` and `Distinct` nodes and compile it to one SQL statement. Every `Scan` MUST carry the schema's `rbacRowPredicateSql`, the organisation boundary, the `_deleted` filter and the caller's visible columns, applied inside the scan. `Join` MUST support relation columns across registers. `searchObjects` MUST compile its flat query into a one-`Scan` plan and run through the same executor.

#### Scenario: Join across registers
- GIVEN `Scan(bag/pand)` joined on `heeftAdres` to `Scan(bag/adres)` and left-joined on `betreftPand` to `Scan(vergunningen/vergunning)`
- WHEN the plan runs for user `jan`
- THEN one SQL statement is issued and every row's objects are ones `jan` may list
- @e2e exclude {engine unit; PHPUnit}

#### Scenario: Existing list goes through the plan
- GIVEN the existing list test suite
- WHEN `searchObjects` compiles to a one-scan plan
- THEN every existing list test still passes
- @e2e exclude {regression; PHPUnit}

### Requirement: A scan MUST be able to unpivot its visible properties into triples (REQ-SEA-004)

A `Scan` in unpivot mode MUST produce `(subject, predicate, object, datatype, lang)` rows over every column the caller may read, so an unbound predicate pattern can be answered. The number of unpivoted columns per plan MUST be capped (default 2,000) and exceeding it MUST fail with `query_too_complex`. A boolean property's object MUST be the text `true` or `false` on every database (the adapter normalises it, as PostgreSQL stores a boolean and SQLite and MySQL an integer), a scan with no readable property MUST return no triples without a syntax error on every dialect, and properties that sanitise to one column MUST yield each triple once.

#### Scenario: Unbound predicate
- GIVEN schema `pand` with visible columns `bouwjaar` and `straat` and a hidden `taxatie`
- WHEN `SELECT DISTINCT ?p WHERE { ?s a ex:Pand ; ?p ?o }` runs for a user without `taxatie`
- THEN `ex:bouwjaar` and `ex:straat` are bound and `ex:taxatie` is not
- @e2e exclude {engine unit; PHPUnit}

### Requirement: A scan MUST be able to expand nested arrays into rows (REQ-SEA-005)

A `Scan` MUST expand a JSON array column of objects into one row per element with a skolem subject, using `JSON_TABLE` (MySQL, MariaDB), `jsonb_array_elements` (PostgreSQL) or `json_each` (SQLite), so patterns on nested objects can join and filter.

#### Scenario: Pattern into an array of contacts
- GIVEN an object with `contacten: [{email: a}, {email: b}]`
- WHEN `SELECT ?e WHERE { <iri> ex:contacten ?c . ?c ex:email ?e }` runs
- THEN `a` and `b` are bound and `?c` binds `{doc}#this/contacten/0` and `{doc}#this/contacten/1`
- @e2e exclude {engine unit; PHPUnit}

### Requirement: The engine MUST traverse relations recursively with a depth cap (REQ-SEA-006)

A `Recursive` node over one or more relation columns MUST compile to `WITH RECURSIVE` with the depth cap (default 8) and MUST report truncation when the cap cut a path.

#### Scenario: Transitive parent
- GIVEN a chain of 12 objects linked by `ex:parent`
- WHEN `SELECT ?a WHERE { <leaf> ex:parent+ ?a }` runs with cap 8
- THEN 8 ancestors are bound and the result is marked truncated
- @e2e exclude {engine unit; PHPUnit}

### Requirement: The engine MUST group, aggregate and nest plans (REQ-SEA-007)

A `Group` node MUST accept arbitrary grouping expressions and the aggregates COUNT, SUM, MIN, MAX, AVG, SAMPLE and GROUP_CONCAT; a plan MUST be usable as a derived table and as a correlated subquery for EXISTS and NOT EXISTS.

#### Scenario: Count per type
- GIVEN registers `bag` and `vergunningen`
- WHEN `SELECT ?t (COUNT(?s) AS ?n) WHERE { ?s a ?t } GROUP BY ?t` runs
- THEN one row per visible schema with the count of rows the caller may list
- @e2e exclude {engine unit; PHPUnit}

### Requirement: The adapter MUST NOT write access predicates or read tables outside the engine (REQ-SEA-008)

The SPARQL adapter MUST obtain data only through `executePlan` and MUST NOT contain SQL referencing a magic table, `_owner`, `_organisation` or an authorization column.

#### Scenario: Static check
- GIVEN `lib/Service/Sparql/**`
- WHEN the static check runs
- THEN no SQL string, `IDBConnection` use or `QueryBuilder` use is found there
- @e2e exclude {static check; PHPUnit architecture test}
