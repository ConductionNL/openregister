# RDF serialisation and RDF data ingest

## Why

OpenRegister promises "JSON-LD and Linked Data" in its App Store text. What ships today, measured on `main` (25 Dec 2026):

- Read side only. `GET /api/objects/{register}/{schema}[/{id}]` answers `Accept: application/ld+json` with JSON-LD (`openspec/specs/json-ld-output/spec.md`). The `@context` per schema is served at `/api/contexts/{register}/{schema}`. Every other RDF syntax is absent: no Turtle, no N-Triples, no N-Quads or TriG, no RDF/XML.
- No ingest. The same spec forbids it: "Write endpoints MUST NOT accept or interpret `application/ld+json` request bodies". A municipality that holds its data as Turtle, or receives it from a linked-data pipeline, cannot load it without writing a converter first.
- Vocabularies come in, data does not. The change `schema-import-external-sources` (on `main`, built 22 Dec 2026) imports Turtle and JSON-LD **vocabularies** as schemas through `sweetrdf/easyrdf`, and writes the class IRI into `configuration['x-rdf-class']`. The objects of such a schema still leave the instance as plain JSON or JSON-LD under OpenRegister's own terms, not under the vocabulary's.
- No register-level description. There is no document a harvester or a catalogue can read to learn what a register holds, which formats it serves and where the vocabulary lives. OpenCatalogi renders DCAT-AP-NL for its publications; registers themselves are invisible to linked-data tooling.

Ruben (25 Dec 2026) asked for full support, specced before building. Two hard constraints came with it. **OpenRegister works without sidecars:** everything in this change runs inside the Nextcloud app, in PHP, with no external service, ExApp, triple store or SPARQL engine. **RDF is an adapter on the magic engine:** output reads what the engine renders, ingest writes through `ObjectService`, and the adapter owns no store and no RBAC.

## What changes

- **Six output syntaxes for objects and collections.** `objects#show` and `objects#index` serve Turtle, N-Triples, N-Quads, TriG, RDF/XML and JSON-LD, chosen by `Accept` or by a `_format` query parameter. The RDF is derived from the JSON-LD that already exists, so every syntax says the same thing as the JSON-LD and passes through the same RBAC, multitenancy and property-level filtering. Nothing changes for callers that send no `Accept` header.
- **Standard IRIs: thing and document split.** Ruben (25 Dec 2026): follow the standard even if it breaks what we do today. The thing (a person, a permit) gets the hash IRI `{doc}#this`; the document `{doc}` is the canonical object URL that `@id` carried until now, and it keeps answering `200` in every syntax. Record metadata moves to the document node, data stays on the thing. This is the one breaking change; it ships first, alone, with a one-release legacy switch (`design.md` section 12). The class and property IRIs stay the hash terms on the schema's context document, which now answers Turtle with the RDFS/OWL vocabulary. The register gets one new IRI, `/api/ld/{register}`, which names its graph and serves its description.
- **Schema as vocabulary.** `GET /api/contexts/{register}/{schema}` negotiated as RDF returns the schema as RDFS/OWL: one class, one property per schema property, datatypes from JSON Schema formats, relations as object properties, `rdfs:subClassOf` from `allOf`, and `dcterms:conformsTo` plus `owl:equivalentClass` to the imported source when `x-rdf-class` is set. A `Link` header points at the SHACL shapes graph that the sibling change `shacl-validation` generates. The vocabulary round-trips through the importer of `schema-import-external-sources`.
- **Register description and dump.** `GET /api/ld/{register}` describes the register as `void:Dataset`, `dcat:Dataset` and `ldp:BasicContainer` with one `dcat:Distribution` per format, the vocabulary IRIs and the count of objects the engine lets the caller read. `GET /api/ld/{register}/dump` streams every readable object of the register in N-Quads, TriG, N-Triples or Turtle, page by page, so a ten-thousand-object register leaves the instance in bounded memory. Anonymous dumps are off by default and switched on per register.
- **Partial LDP.** Objects are LDP RDF Sources, schema collections and registers are paged LDP Basic Containers; create, replace and delete go through the standard verbs onto `ObjectService`. `design.md` section 7.1 says exactly what is claimed and what is not (no `Prefer`, no Direct or Indirect containers, no binary resources, no PATCH).
- **Ingest.** `POST /api/objects/{register}/{schema}` and `PUT .../{id}` accept Turtle, N-Triples, JSON-LD, N-Quads, TriG and RDF/XML bodies for one object. `POST /api/ld/{register}/ingest/dry-run` and `POST /api/ld/{register}/ingest` take a file or a URL with many subjects of many types and dispatch each subject to the schema whose class IRI it carries. Values are mapped through the schema's JSON-LD context in reverse and then handed to `ObjectService`: the magic engine does validation, RBAC, audit and events; the adapter decides no right. Related subjects can be created in any register where the engine grants the caller the right (`createRelated`, opt-in). Every dry run and every import returns a report that names each subject, each unknown predicate, each dropped value and each blank node, with its reason. Nothing is lost silently.
- **GGM conformance.** Objects of a schema imported from a GGM release carry the GGM class and property IRIs on the thing node and `dcterms:conformsTo` the release. OpenRegister's own metadata sits on the document node and goes away with `_meta=false`; the default is the same for every schema.
- **Performance and caching.** Output is read side. Object writes are untouched. RDF responses carry `ETag`, `Vary: Accept` and `Cache-Control` and answer `If-None-Match` with 304. The JSON-LD-to-quads step is bounded per page; dumps stream.
- **Library.** `sweetrdf/easyrdf` 1.20.0 (already chosen by the importer), `sweetrdf/json-ld` 1.5.0 and `pietercolpaert/hardf` 0.6.3, all PHP, all verified on packagist.org on 25 Dec 2026. Section 5 of `design.md` has the table and the reasons.

## Out of scope

- A triple store, a SPARQL endpoint, SPARQL Update, or any query over the RDF beyond what the object API already filters. The RDF is a projection of the register, not a second store.
- Full W3C Linked Data Platform conformance. Section 7.1 of `design.md` lists the parts that ship (Basic Containers, RDF Sources, create, replace, delete) and the parts that do not (`Prefer`, Direct and Indirect containers, binary resources, PATCH, complete containment in one page).
- Reasoning, inference and OWL semantics on ingest. A subject typed `schema:Person` lands in the schema that declares that class; superclasses are not inferred.
- Importing a vocabulary as a schema. That is `schema-import-external-sources`. This change moves **data**.
- Generating SHACL shapes. That is `shacl-validation`, designed in parallel. This change links to the shapes and consumes nothing from them.
- A DCAT-AP-NL **catalogue**. OpenCatalogi renders `dcat:Catalog` for publications and keeps doing so. OpenRegister emits one dataset description per register that a catalogue can harvest.
- Federated ingest from another OpenRegister (that is `federated-config-sharing` and the URN federation requirements).
- RDFa, HDT, CSVW and Notation3 as syntaxes.

## Impact

- Specs: `openspec/specs/json-ld-output/spec.md` MODIFIED (the read-side-only requirement is retired and the `@id` requirement becomes the thing and document split). New capabilities `rdf-serialisation`, `rdf-vocabulary`, `linked-data-description` and `rdf-ingest`.
- Code: `lib/Service/Rdf/*` (format registry, negotiation, quads from JSON-LD, serialisers, streaming dump, vocabulary builder, register description, parsers, reverse mapper, ingest report), `lib/Controller/ObjectsController.php` (negotiation extended, RDF request bodies on `create()` and `update()`), `lib/Controller/ContextsController.php` (negotiated vocabulary), new `lib/Controller/LinkedDataController.php`, `appinfo/routes.php`, `lib/Service/Import/RecordImport/RecordFileReader.php` (RDF file formats), `lib/Service/Oas/*` (media types documented), `src/` (export format picker, import wizard RDF step, schema "Linked data" panel).
- Dependencies: `sweetrdf/json-ld` `^1.5` (MIT) and `pietercolpaert/hardf` `^0.6.3` (MIT) added; `sweetrdf/easyrdf` `^1.20` (BSD-3-Clause) if the importer change has not added it yet. All PHP `>=8.2` or lower; the app requires `^8.4`.
- Fleet: no fleet app parses OpenRegister's JSON-LD today (grep over apps-extra, 25 Dec 2026). `@id` gains `#this` and a document node appears beside each object; a consumer that cannot update in time sets `openregister.ld_legacy_ids` for one release.
- Security: every RDF read is the rendered object after RBAC; every RDF write is the JSON write path with a different parser in front; the adapter asks the engine for every right. One new public surface: `/api/ld/{register}` for registers with published schemas, rate limited like `/api/contexts/*`; its dump is closed to anonymous callers unless a register switch opens it. Section 9 of `design.md` lists the SSRF, XXE and size controls.

## Screens

See `screens.md`: four small additions to existing screens, no new page.
