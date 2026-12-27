# Proposal: SPARQL endpoint over register data

## Why

OpenRegister already speaks Linked Data on the way out and on the way in. Objects are served as JSON-LD (`json-ld-output`), vocabularies arrive as Turtle, JSON-LD and SHACL (`schema-import-external-sources`), and two sibling changes add Turtle, N-Triples and RDF/XML output with standard thing and document IRIs (`rdf-serialisation`) and SHACL validation (`shacl-validation`). What is missing is the query side. A data steward who wants "every building permit whose address lies in a street that was renamed since 2020" has to page through three object listings and join them by hand. A municipality publishing Woo documents or GGM-shaped data cannot be asked a question by another government's tooling, because that tooling asks in SPARQL.

Ruben decided on 25 Dec 2026 that full SPARQL 1.1 support is to be specified, under two hard rules. OpenRegister must function without sidecars: no triplestore, no ExApp, no external service. And the magic engine must solve all the cases: SPARQL is an adapter that hooks into the engine, and the engine does the data and RBAC handling. Where the engine cannot express a pattern, the engine is extended, and nothing routes around it.

## What changes

- **SPARQL becomes an adapter over the magic engine.** An own SPARQL 1.1 parser produces an algebra; a planner compiles it to a magic query plan over the existing per-register magic tables; the engine runs the plan as one SQL statement with its own RBAC, organisation boundary and property visibility on every scan. There is no copy of the data and no index.
- **Seven engine extensions**, each its own lane, usable by GraphQL and the REST list endpoint as well: a predicate-to-property map per schema, an IRI resolver, a query plan with join steps, an unpivot scan for unbound predicates, nested-array expansion, recursive traversal for property paths, and aggregate and subquery nodes.
- **SPARQL 1.1 Query**: SELECT, ASK, CONSTRUCT, DESCRIBE with the full operator set, property paths including `*` and `+` behind a depth cap, `or:search` as a full-text function on the engine's `_search`.
- **SPARQL 1.1 Update** through `ObjectService` only: `INSERT DATA`, `DELETE DATA` and `DELETE/INSERT WHERE` map onto object creates, updates and deletes in one transaction, so RBAC, JSON Schema and SHACL validation, audit and events apply unchanged. Register-wide and graph-management operations are refused.
- **Federated query** (`SERVICE`) against an administrator allowlist, every IRI through `SafeFetchUrl` at call time, bounded in calls, rows and time.
- **SPARQL Protocol endpoints**: `GET` and `POST /api/sparql`, `/api/sparql/{register}`, `POST /api/sparql/update`, results in JSON, XML, CSV and TSV, and Turtle, N-Triples, RDF/XML and JSON-LD for graphs.
- **Access control that holds for arbitrary queries** because the adapter never writes an access predicate: every scan is the engine's. Anonymous callers are the `public` principal, switchable off.
- A **service description** and a **VoID and DCAT description** per register, the register IRI `/api/ld/{register}` being the graph name.
- A **query page** at `/sparql` on the maintained Yasgui fork (`@zazuko/yasgui` 4.6.2, MIT).
- An **embedding contract** for `shacl-validation`: run a constraint query against a focus node, including an object that is not saved yet, as the system principal.
- **Limits**: timeout, result caps, pattern and column caps, update caps, rate limits, load shedding.

## Out of scope

- **A triplestore sidecar or any external store.** Not required, not shipped, not recommended.
- **An index or quad table of any kind.** The first draft had one; Ruben's rule that the engine does the data handling removed it.
- **`LOAD`, `COPY`, `MOVE`, `ADD`, `CREATE GRAPH`, `DROP` or `CLEAR` of a register.** Register lifecycle stays on the register API.
- **Entailment** (RDFS or OWL inference), custom SPARQL functions beyond `or:search`, GeoSPARQL.
- **File contents.** The file IRI is exposed when `rdf-serialisation` emits it; the bytes are not.
- **Thing and document IRIs, 303 or hash, LDP, RDF ingest over the object API.** Owned by `rdf-serialisation`. This change consumes the IRI rule through one resolver class.
- **SHACL shapes, storage and the validation report.** Owned by `shacl-validation`. This change provides the engine it calls.

## Impact

- **Engine:** `MagicMapper` gains a plan executor and the extensions above. `searchObjects` compiles its flat query into a one-scan plan so there is one executor, not two.
- **Database:** no new tables. Query load grows with SPARQL use; every statement is bounded by the limits.
- **Write path:** unchanged. Update requests are ordinary `ObjectService` calls.
- **New routes:** `/api/sparql`, `/api/sparql/{register}`, `/api/sparql/update`, `/api/sparql/void`, their CORS `OPTIONS` routes, the page `/sparql`, and `/api/settings/sparql`.
- **New dependencies:** none in PHP beyond `sweetrdf/easyrdf` (already present). Frontend: `@zazuko/yasgui` 4.6.2 (MIT). Rejected: `semsol/arc2` (GPL-2.0-or-later).
- **Sibling changes:** `rdf-serialisation` owns the IRI rule and `/api/ld/{register}`; until it lands the resolver uses the `json-ld-output` `@id` rule. `shacl-validation` consumes design section 8 and is called by every Update through `ObjectService`.
- **Affected specs:** `json-ld-output` (the predicate map derives from the context), `rbac-scopes`, `authorization-rbac` and `organisation-tenancy-scope` (reused as is), `search-index` (stays true), `admin-query-console` (the same limit vocabulary).
