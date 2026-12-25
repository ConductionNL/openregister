# Proposal: SPARQL endpoint over register data

## Why

OpenRegister already speaks Linked Data on the way out and on the way in. Objects are served as JSON-LD (`json-ld-output`), vocabularies arrive as Turtle, JSON-LD and SHACL (`schema-import-external-sources`), and two sibling changes add Turtle, N-Triples and RDF/XML output with stable object IRIs (`rdf-serialisation`) and SHACL validation (`shacl-validation`). What is missing is the query side. A data steward who wants "every building permit whose address lies in a street that was renamed since 2020" has to page through three object listings and join them by hand. A municipality publishing Woo documents or GGM-shaped data cannot be asked a question by another government's tooling, because that tooling asks in SPARQL.

Ruben decided on 25 Dec 2026 that full SPARQL 1.1 Query support is to be specified, with one hard constraint: OpenRegister must function without sidecars. The endpoint runs inside OpenRegister, in PHP, on OpenRegister's own database. No triplestore, no ExApp, no external service is required. This matches the `search-index` capability, which already guards that OpenRegister runs without an external search index.

## What changes

- A **triple index**: one quad table in OpenRegister's database, filled from the same JSON-LD view that `json-ld-output` and `rdf-serialisation` produce, kept current in the object write path, rebuildable with one `occ` command.
- A **SPARQL 1.1 Query engine in PHP**: an own parser for the SPARQL 1.1 grammar, an algebra, and a compiler that turns one query into one SQL statement over the triple index, run through Nextcloud's `IDBConnection` on MySQL, MariaDB and PostgreSQL.
- A **SPARQL Protocol endpoint**: `GET` and `POST /api/sparql` over every register the caller may read, `/api/sparql/{register}` over one register, with SELECT and ASK results in JSON, XML, CSV and TSV, and CONSTRUCT and DESCRIBE results in Turtle, N-Triples, RDF/XML and JSON-LD.
- **Access control that holds for arbitrary queries**: the engine never sees a triple the caller may not read. The visibility predicate is the one the object listing already uses, so a SPARQL answer and a `GET /api/objects` answer can never disagree. Anonymous callers get the `public` principal and see published data only.
- A **service description** at the endpoint and a **VoID and DCAT description** of the dataset per register.
- A **query page** in OpenRegister built on the maintained Yasgui fork (`@zazuko/yasgui`, MIT).
- An **embedding contract** for `shacl-validation`: run a SPARQL constraint against a focus node, including an object that is not saved yet.
- **Limits**: query timeout, result caps, pattern caps, rate limits and load shedding.

## Out of scope

- **SPARQL 1.1 Update.** Every write goes through OpenRegister validation and RBAC. A later change may map `INSERT DATA` of one named graph onto an object write; this change does not.
- **Federated query (`SERVICE`).** Rejected with `unsupported_feature` in this version. A later change may allow it against an administrator allowlist, every URL checked by `SafeFetchUrl`.
- **A triplestore sidecar.** Not required, not shipped, not recommended. The triple index and its write hook are the seam an optional, off-by-default accelerator would attach to in a later change. OpenRegister works fully without one.
- **Entailment** (RDFS or OWL inference), custom SPARQL functions, full-text search as a SPARQL function, and GeoSPARQL.
- **File contents.** `_files` are not indexed. The file's IRI is, when `rdf-serialisation` emits it.
- **Stable object IRIs and RDF ingest.** Owned by `rdf-serialisation`. This change consumes the IRI rule, it does not define it.
- **SHACL shapes, their storage and the validation report.** Owned by `shacl-validation`. This change provides the engine it calls.

## Impact

- **Database:** one new table `oc_openregister_triples` and one index-state table `oc_openregister_triple_graphs`. Sizing: about 25 triples per object at roughly 150 bytes a row plus indexes; one million objects is in the order of 4 GB. Per-register exclusion keeps it bounded.
- **Write path:** every object create, update and delete also replaces that object's graph in the triple index, in the same transaction. Bulk imports batch the writes and may defer them to a background job.
- **New routes:** `/api/sparql`, `/api/sparql/{register}`, `/api/sparql/void`, their CORS `OPTIONS` routes, and the page route `/sparql`.
- **New dependencies:** none in PHP beyond `sweetrdf/easyrdf` (already a dependency through `schema-import-external-sources`) for RDF result serialisation. The parser and engine are own code. In the frontend `@zazuko/yasgui` 4.6.2 (MIT).
- **Rejected dependency:** `semsol/arc2` 3.1.0 (GPL-2.0-or-later, SPARQL 1.0 plus parts of 1.1, MySQL-only store). See design section 2.
- **Sibling changes:** `rdf-serialisation` must land its IRI rule first, or this change ships with the `json-ld-output` `@id` rule and adopts the sibling's rule when it lands. `shacl-validation` consumes section 8 of the design.
- **Affected specs:** `json-ld-output` (the index derives from it), `rbac-scopes` and `authorization-rbac` (reuse of the row predicate), `search-index` (stays true: no external index), `public-access-links` (a link principal may query its own object graph).
