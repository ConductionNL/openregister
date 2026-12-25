# RDF serialisation and RDF data ingest

## Why

OpenRegister promises "JSON-LD and Linked Data" in its App Store text. What ships today, measured on `main` (25 Dec 2026):

- Read side only. `GET /api/objects/{register}/{schema}[/{id}]` answers `Accept: application/ld+json` with JSON-LD (`openspec/specs/json-ld-output/spec.md`). The `@context` per schema is served at `/api/contexts/{register}/{schema}`. Every other RDF syntax is absent: no Turtle, no N-Triples, no N-Quads or TriG, no RDF/XML.
- No ingest. The same spec forbids it: "Write endpoints MUST NOT accept or interpret `application/ld+json` request bodies". A municipality that holds its data as Turtle, or receives it from a linked-data pipeline, cannot load it without writing a converter first.
- Vocabularies come in, data does not. The change `schema-import-external-sources` (on `main`, built 22 Dec 2026) imports Turtle and JSON-LD **vocabularies** as schemas through `sweetrdf/easyrdf`, and writes the class IRI into `configuration['x-rdf-class']`. The objects of such a schema still leave the instance as plain JSON or JSON-LD under OpenRegister's own terms, not under the vocabulary's.
- No register-level description. There is no document a harvester or a catalogue can read to learn what a register holds, which formats it serves and where the vocabulary lives. OpenCatalogi renders DCAT-AP-NL for its publications; registers themselves are invisible to linked-data tooling.

Ruben (25 Dec 2026) asked for full support, specced before building. One hard constraint came with it: **OpenRegister works without sidecars.** Everything in this change runs inside the Nextcloud app, in PHP, with no external service, ExApp, triple store or SPARQL engine.

## What changes

- **Six output syntaxes for objects and collections.** `objects#show` and `objects#index` serve Turtle, N-Triples, N-Quads, TriG, RDF/XML and JSON-LD, chosen by `Accept` or by a `_format` query parameter. The RDF is derived from the JSON-LD that already exists, so every syntax says the same thing as the JSON-LD and passes through the same RBAC, multitenancy and property-level filtering. Nothing changes for callers that send no `Accept` header.
- **Stable IRIs, no migration.** The object IRI stays the canonical object URL that `@id` carries today. The class and property IRIs stay the hash terms on the schema's context document. Those IRIs now dereference in every RDF syntax: the context URL answers Turtle with the RDFS/OWL vocabulary of the schema. The register gets one new IRI, `/api/ld/{register}`, which names its graph and serves its description.
- **Schema as vocabulary.** `GET /api/contexts/{register}/{schema}` negotiated as RDF returns the schema as RDFS/OWL: one class, one property per schema property, datatypes from JSON Schema formats, relations as object properties, `rdfs:subClassOf` from `allOf`, and `dcterms:conformsTo` plus `owl:equivalentClass` to the imported source when `x-rdf-class` is set. A `Link` header points at the SHACL shapes graph that the sibling change `shacl-validation` generates. The vocabulary round-trips through the importer of `schema-import-external-sources`.
- **Register description and dump.** `GET /api/ld/{register}` describes the register as `void:Dataset` and `dcat:Dataset` with one `dcat:Distribution` per format, the vocabulary IRIs and the count of readable objects. `GET /api/ld/{register}/dump` streams every readable object of the register in N-Quads, TriG, N-Triples or Turtle, page by page, so a ten-thousand-object register leaves the instance in bounded memory.
- **Ingest.** `POST /api/objects/{register}/{schema}` and `PUT .../{id}` accept Turtle, N-Triples, JSON-LD, N-Quads, TriG and RDF/XML bodies for one object. `POST /api/ld/{register}/ingest/dry-run` and `POST /api/ld/{register}/ingest` take a file or a URL with many subjects of many types and dispatch each subject to the schema whose class IRI it carries. Values are mapped through the schema's JSON-LD context in reverse and then enter the existing save pipeline: validation, RBAC, audit, events. Every dry run and every import returns a report that names each subject, each unknown predicate, each dropped value and each blank node, with its reason. Nothing is lost silently.
- **GGM conformance.** Objects of a schema imported from a GGM release carry the GGM class and property IRIs in their RDF, `dcterms:conformsTo` the release, and nothing else that GGM does not define unless the caller asks for the OpenRegister metadata terms.
- **Performance and caching.** Output is read side. Object writes are untouched. RDF responses carry `ETag`, `Vary: Accept` and `Cache-Control` and answer `If-None-Match` with 304. The JSON-LD-to-quads step is bounded per page; dumps stream.
- **Library.** `sweetrdf/easyrdf` 1.20.0 (already chosen by the importer), `sweetrdf/json-ld` 1.5.0 and `pietercolpaert/hardf` 0.6.3, all PHP, all verified on packagist.org on 25 Dec 2026. Section 5 of `design.md` has the table and the reasons.

## Out of scope

- A triple store, a SPARQL endpoint, SPARQL Update, or any query over the RDF beyond what the object API already filters. The RDF is a projection of the register, not a second store.
- Full W3C Linked Data Platform conformance (containers with LDP write semantics, `Prefer` headers, paging per LDP-Paging). Section 7 of `design.md` says which headers are sent and why the LDP claim is not made.
- Reasoning, inference and OWL semantics on ingest. A subject typed `schema:Person` lands in the schema that declares that class; superclasses are not inferred.
- Importing a vocabulary as a schema. That is `schema-import-external-sources`. This change moves **data**.
- Generating SHACL shapes. That is `shacl-validation`, designed in parallel. This change links to the shapes and consumes nothing from them.
- A DCAT-AP-NL **catalogue**. OpenCatalogi renders `dcat:Catalog` for publications and keeps doing so. OpenRegister emits one dataset description per register that a catalogue can harvest.
- Federated ingest from another OpenRegister (that is `federated-config-sharing` and the URN federation requirements).
- RDFa, HDT, CSVW and Notation3 as syntaxes.

## Impact

- Specs: `openspec/specs/json-ld-output/spec.md` MODIFIED (the read-side-only requirement is retired and the `@id` requirement gains the IRI-stability rule). New capabilities `rdf-serialisation`, `rdf-vocabulary`, `linked-data-description` and `rdf-ingest`.
- Code: `lib/Service/Rdf/*` (format registry, negotiation, quads from JSON-LD, serialisers, streaming dump, vocabulary builder, register description, parsers, reverse mapper, ingest report), `lib/Controller/ObjectsController.php` (negotiation extended, RDF request bodies on `create()` and `update()`), `lib/Controller/ContextsController.php` (negotiated vocabulary), new `lib/Controller/LinkedDataController.php`, `appinfo/routes.php`, `lib/Service/Import/RecordImport/RecordFileReader.php` (RDF file formats), `lib/Service/Oas/*` (media types documented), `src/` (export format picker, import wizard RDF step, schema "Linked data" panel).
- Dependencies: `sweetrdf/json-ld` `^1.5` (MIT) and `pietercolpaert/hardf` `^0.6.3` (MIT) added; `sweetrdf/easyrdf` `^1.20` (BSD-3-Clause) if the importer change has not added it yet. All PHP `>=8.2` or lower; the app requires `^8.4`.
- Fleet: no fleet app parses OpenRegister's JSON-LD today (grep over apps-extra, 25 Dec 2026). The `@id`, `@type` and context IRIs do not change, so existing consumers see identical JSON-LD.
- Security: every RDF read is the rendered object after RBAC; every RDF write is the JSON write path with a different parser in front. One new public surface: `/api/ld/{register}` and its dump, for registers with published schemas, rate limited like `/api/contexts/*`. Section 9 of `design.md` lists the SSRF, XXE and size controls.

## Screens

See `screens.md`: three small additions to existing screens, no new page.
