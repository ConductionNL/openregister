# SHACL validation and generation

## Why

OpenRegister validates objects with JSON Schema and nothing else. The change `schema-import-external-sources` (on `main`, built 22 Dec 2026) made Turtle, JSON-LD and SHACL first-class **import** sources through `sweetrdf/easyrdf`, but it reads a SHACL shape only as a mapping hint. Measured on `main` at 2740650fea4 and on branch `feature/schema-import-external-sources-l5` (25 Dec 2026):

- `RdfShapeProperty` reads `sh:path`, `sh:name`, `sh:description`, `sh:datatype`, `sh:class`, `sh:node`, `sh:minCount`, `sh:maxCount`, `sh:minLength`, `sh:maxLength`, `sh:pattern` and `sh:in`. Of `sh:or` it keeps the first member with a warning. Everything else in SHACL Core is dropped without a trace: `sh:nodeKind`, `sh:hasValue`, `sh:minInclusive` and the other range terms, `sh:equals`, `sh:disjoint`, `sh:lessThan`, `sh:and`, `sh:not`, `sh:xone`, `sh:qualifiedValueShape`, `sh:closed`, `sh:severity`, `sh:message`, `sh:deactivated`, every target other than `sh:targetClass`.
- Nothing validates an object against a shape. A constraint the importer could not express in JSON Schema is not enforced anywhere. The administrator who imported a GGM class believes the GGM rules hold; they do not.
- Nothing generates SHACL. A schema built in OpenRegister cannot tell a linked-data consumer what its objects look like, and a shape imported into OpenRegister cannot be exported again.
- The GGM v3.0.0 release ships `Gemeentelijk Gegevensmodel Linked Data-shapes.ttl` (7,361,845 bytes, verified 25 Dec 2026): 2,336 node shapes, 2,316 `sh:targetClass`, 11,595 property shapes. Its census shows what municipal data actually needs: `sh:nodeKind` 2,805 times, `sh:class` 2,786, `sh:hasValue` 1,676, `sh:in` 1,155, `sh:node` 19, `sh:pattern` 17. Three of those four most used terms are ignored today.

Ruben (25 Dec 2026) asked for full SHACL support, specced before building, with two hard rules: **OpenRegister functions without sidecars** (the validator runs inside the Nextcloud app, in PHP; no pySHACL ExApp, no JVM engine, no external service), and **the magic engine solves every case**: the validator is an adapter hooked into the engine's write path, and the engine does the data and RBAC handling. Ruben's answers to the design's twelve questions are recorded in design section 12.

## What changes

- **Shapes attached to a schema, in its configuration.** A schema carries zero or more SHACL shapes slices in `configuration.shacl`: imported with the schema, uploaded as Turtle or JSON-LD, or fetched from a schema provider URL. Each carries provenance (source, URL, version, sha256, licence, fetched at). Only the slice of a shapes file that the schema's class reaches is stored, so the 7.4 MB GGM file costs a few kilobytes per schema and travels with the schema through export, import and config sharing. No new table.
- **A SHACL Core validator in PHP** (`lib/Service/Shacl/`) over `sweetrdf/easyrdf` graphs, covering every SHACL Core constraint component, every Core target, severities, `sh:deactivated` and `sh:message`, **packaged as an adapter on the magic engine's write path** (a kernel port `ObjectWriteValidatorInterface`); related objects are read only through the engine, as the system principal. The W3C SHACL test suite (data-shapes test suite, Core part) is the conformance oracle; it is not shipped.
- **Validation on write.** Per schema a mode `off`, `warn` or `enforce`; attaching shapes (an import, the GGM preset, an upload) sets `enforce`. JSON Schema validation runs first and stays the storage contract. In `enforce`, a result with severity `sh:Violation` refuses the write with 422. In `warn`, the report is recorded on the object and the write goes through. `sh:Warning` and `sh:Info` never block. Every switch into `enforce` starts a bulk run over the stored objects, and an import into a schema that already holds data previews how many would violate before attaching (design 12b).
- **The W3C validation report.** Every run yields an `sh:ValidationReport`, served as JSON-LD or Turtle, and mapped onto OpenRegister's existing error model (`property`, `keyword`, `message`, `errors`), so the UI and every app consuming the 422 body keep working.
- **On demand and in bulk.** Validate a stored object, validate a body without saving, and validate every object of a schema as a bulk job that fills the existing "Invalid" view, with an `occ` command for operators.
- **Generate SHACL from any schema.** `GET /api/shapes/{register}/{schema}` serves the shape of a schema: generated from its JSON Schema, unioned with the attached shapes. The URL dereferences, is advertised with a `Link rel="http://www.w3.org/ns/shacl#shapesGraph"` header on the object and context routes, and round-trips through the importer.
- **Importer upgrade.** The RDF importer maps the complete SHACL Core subset that JSON Schema can express, and keeps what it cannot express as an attached shape instead of dropping it. The preview says per constraint whether it became JSON Schema or stays a shape.
- **SHACL-SPARQL as a separate, conditional requirement.** `sh:sparql` constraints run through the SPARQL engine adapter of the sibling change `sparql-endpoint` (compiled onto magic queries, no quad table). Without that engine they are reported as `sh:Info`, never silently passed.

## Out of scope

- A sidecar validator of any kind (pySHACL ExApp, TopBraid SHACL or Apache Jena on a JVM, a hosted service). Ruled out by Ruben's constraint; the design records them only to say why the comparison was not made.
- SHACL Advanced Features (`sh:rule`, SHACL functions, node expressions) and SHACL-JS.
- Entailment. The data graph is the object as JSON-LD, plus the `rdf:type` of related objects. No RDFS or OWL inference.
- A SPARQL engine. Owned by `sparql-endpoint`; this change consumes its interface.
- Stable object IRIs, RDF output syntaxes and RDF ingest. Owned by `rdf-serialisation`; this change consumes the IRI rule and reuses its quad builder when it lands.
- Validating a shapes graph against the SHACL-SHACL meta-shapes. Parse errors and missing targets are reported; shape well-formedness beyond that is the author's.
- Any `/settings/user/openregister` page.

## Impact

- **Specs:** new capabilities `shacl-validation` and `shacl-shapes-export`; `schema-import` gains three requirements (full Core mapping, kept-as-shape, auto-attach). `objects-crud` is unchanged in text: the 422 body keeps its shape and gains a `report` member.
- **Code:** `lib/Kernel/Contracts/Core/ObjectWriteValidatorInterface.php` (the port), `lib/Service/Shacl/*` (adapter, parser and slicer, compiler, validator with one class per constraint component, data graph builder, neighbour reader over `ObjectServiceInterface`, report, error mapper, generator), `ConfigurationEntryRules` (`shacl` added to the pass-through list with value and size rules), `ObjectService::saveObject()` (calls the registered write validators after JSON Schema), `ObjectsController` and `SchemasController` (new routes), `ShapesController` (dereferenceable shapes), `lib/Command/ShaclValidateCommand.php`, `lib/BackgroundJob/ShaclBulkValidationJob.php`, `RdfShapeProperty` and `RdfShapeMapper` (full mapping, kept-as-shape), `src/views/schema/SchemaShapesTab.vue`, `src/modals/schema/AttachShapes.vue`, `src/sidebars/object/ValidationReport.vue`, the import wizard preview.
- **Database:** nothing. Slices live in `configuration.shacl` (`Types::JSON`, capped at 1 MiB per schema); the last report per object lives in `ObjectEntity::$validation`, the block the bulk validate run already writes.
- **Dependencies:** none new. `sweetrdf/easyrdf` `^1.20` (BSD-3-Clause, PHP `^8.0`, 1.20.0 released 22 Dec 2026) is already required by the importer; its transitive `ml/json-ld` 1.2.1 (MIT) does JSON-LD to RDF. Verified on packagist.org on 25 Dec 2026. No PHP SHACL validator exists on Packagist (design section 2).
- **Write path:** one extra step per create and update when the schema's mode is not `off`. Budget: 40 ms at p95 for a schema with up to 50 property shapes, inside the 500 ms create budget of `object-write-sub-500ms`. The compiled shape set is cached per schema version and shapes hash.
- **Sibling changes:** `sparql-endpoint` (SHACL-SPARQL, lane L9 depends on its lane I), `rdf-serialisation` (IRI rule and `QuadsFromJsonLd`; until it lands the `json-ld-output` `@id` rule and `ml/json-ld` are used directly).
- **Fleet:** apps read the 422 body as before. A new `report` member and new `keyword` values prefixed `sh:` appear only for schemas whose mode is `enforce`; no schema is in `enforce` after upgrade, and schemas imported from GGM before this change get shapes only when an administrator attaches them.

## Screens

See `screens.md`: a Shapes tab on the schema page, an attach dialog, a validation report panel in the object sidebar, and two additions to the import wizard preview. No boards are drawn for this change.
