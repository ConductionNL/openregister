# rdf-ingest Specification

## Purpose

Create and update register objects from Turtle, N-Triples, N-Quads, TriG, RDF/XML and JSON-LD: one object through the existing write routes, many subjects of many schemas through a register-level dry run and import from a body, a file or a URL. Values are mapped through the schema's JSON-LD context in reverse and then handed to `ObjectService`, so the magic engine does validation, RBAC, audit and events; the adapter owns no store and decides no right. Every drop is reported; nothing is lost silently. Everything runs in the PHP app; no sidecar.

## ADDED Requirements

### Requirement: Write routes MUST accept one object in any RDF syntax

`POST /api/objects/{register}/{schema}` and `PUT /api/objects/{register}/{schema}/{id}` MUST accept a request body whose `Content-Type` is `text/turtle`, `application/n-triples`, `application/n-quads`, `application/trig`, `application/rdf+xml` or `application/ld+json`, parse it in process with the request URL as base, select the subject (the single subject, or the one typed with the schema's class, or on PUT the one whose IRI is the object's thing or document IRI; `<>` and a blank node are accepted on POST), map it through the schema context in reverse and pass the result to the same `ObjectService` create or update call the JSON body reaches. The engine's right check MUST run before mapping. The response MUST be the JSON API's (`201` with `Location` or `200`, the saved object) in the negotiated format. A `Content-Type` outside the list MUST answer `415 unsupported_media_type`; a body that does not parse `422 rdf_parse_failed` with `line`, `column` and `message`; a body with no usable subject `422 rdf_no_subject`; several candidate subjects `422 rdf_multiple_subjects`; a typed subject whose types exclude the schema's class `422 rdf_type_mismatch`. `_dryRun=true` MUST return the report and the mapped JSON without saving. An `Accept: application/ld+json` header on a JSON body MUST keep having no effect on the write. Document-node triples (`foaf:primaryTopic`, `or:` metadata) in the body MUST be ignored with a `note`, never stored.

#### Scenario: Create from Turtle
- GIVEN a schema `persoon` with class IRI `<C>` and a caller the engine lets create
- WHEN they POST `<> a <C> ; <name> "Anna" ; <birthDate> "1990-01-01"^^xsd:date .` with `Content-Type: text/turtle`
- THEN the status is 201 with `Location` and the saved object has `name = "Anna"` and `birthDate = "1990-01-01"`
- AND the audit row equals the JSON create's with `source: rdf-ingest`
- @e2e exclude an API write contract with no screen; asserted by phpunit:Controller\ObjectsControllerRdfIngestTest::testCreateFromTurtle and Newman tests/integration/openregister-rdf.postman_collection.json

#### Scenario: Update from JSON-LD with the instance's own context
- GIVEN an existing object
- WHEN its thing IRI is PUT with a JSON-LD body whose `@context` is the schema's context URL
- THEN the context is resolved locally, nothing is fetched, and the object is updated
- @e2e exclude an API write contract with no screen; asserted by phpunit:Controller\ObjectsControllerRdfIngestTest::testUpdateFromJsonLdResolvesOwnContextLocally

#### Scenario: Remote context refused
- WHEN a JSON-LD body references `@context: "https://example.org/ctx"`
- THEN the status is 422 with `error: rdf_remote_context_refused` and no request leaves the instance
- @e2e exclude a security rule with no screen; asserted by phpunit:Service\Rdf\RdfParserRegistryTest::testRemoteContextIsRefusedWithoutFetch (fake HTTP client that fails on every call)

#### Scenario: Parse error names the place
- WHEN a Turtle body is missing a final `.`
- THEN the status is 422 with `error: rdf_parse_failed` and `line` and `column`
- @e2e exclude an HTTP error contract with no screen; asserted by phpunit:Controller\ObjectsControllerRdfIngestTest::testParseErrorCarriesLineAndColumn

#### Scenario: Forbidden before parsing completes
- GIVEN a caller the engine refuses to create
- WHEN they POST a valid Turtle body
- THEN the status and slug equal the JSON create's 403 and nothing is written
- @e2e exclude an access rule with no screen; asserted by phpunit:Controller\ObjectsControllerRdfIngestTest::testForbiddenMatchesJsonRoute

#### Scenario: Validation error carries the subject
- WHEN the mapped object fails the engine's schema validation
- THEN the status is 422 with the JSON API's validation error and a `subject` field holding the IRI
- @e2e exclude an HTTP error contract with no screen; asserted by phpunit:Controller\ObjectsControllerRdfIngestTest::testValidationErrorIsTheJsonOneWithSubject

#### Scenario: Metadata in the body is ignored
- WHEN a PUT body carries `<{doc}> or:version "9.0.0"` beside the thing's triples
- THEN the object's version is whatever the engine assigns and the report has a `note` row `document metadata ignored`
- @e2e exclude a mapping rule with no screen; asserted by phpunit:Service\Rdf\ObjectFromQuadsTest::testDocumentMetadataIsNeverStored

### Requirement: Unknown predicates and unstorable values MUST be reported, never dropped silently

The reverse mapper MUST produce a `dropped` row `{subject, predicate, value, reason}` for every predicate the schema context does not map, for every language-tagged literal not stored, for every untyped blank node with nowhere to land, for every related subject not created and for every `schema:MediaObject` node. The rows MUST be in the response of every dry run and every import. With `strict=true` any `dropped` row MUST fail the whole request with `422 rdf_dropped_values` and nothing written. A literal whose datatype the property cannot hold MUST be passed to the engine's validation, not dropped.

#### Scenario: Unknown predicate reported
- WHEN a Turtle body carries a predicate `<https://example.org/nickname>` no property maps to
- THEN the object is saved without it and the report has a `dropped` row with that predicate and reason `no property maps to this predicate`
- @e2e exclude a mapping rule with no screen; asserted by phpunit:Service\Rdf\ObjectFromQuadsTest::testUnknownPredicateIsDroppedWithReason

#### Scenario: Strict refuses
- WHEN the same body is sent with `strict=true`
- THEN the status is 422 with `error: rdf_dropped_values`, the report as body, and no object written
- @e2e exclude a mapping rule with no screen; asserted by phpunit:Controller\ObjectsControllerRdfIngestTest::testStrictRefusesDrops

#### Scenario: Wrong datatype reaches validation
- WHEN an `integer` property receives `"2020-01-01"^^xsd:date`
- THEN the response is the engine's validation error, not a `dropped` row
- @e2e exclude a mapping rule with no screen; asserted by phpunit:Service\Rdf\ObjectFromQuadsTest::testDatatypeMismatchGoesToValidation

### Requirement: Language-tagged literals MUST be mapped by property kind

For a property configured as a language map every tagged literal MUST be stored under its tag. For a plain string property the literal tagged with the `language` parameter (default the register's language, else `nl`, then `en`) MUST win, an untagged literal MUST win over any tagged one, the others MUST be `dropped` rows with reason `language not stored`, and a single tagged literal MUST be stored with a `note` row.

#### Scenario: Language map collects all
- GIVEN `title` is a language map
- WHEN the body carries `"Vergunning"@nl` and `"Permit"@en`
- THEN the saved `title` is `{"nl": "Vergunning", "en": "Permit"}`
- @e2e exclude a mapping rule with no screen; asserted by phpunit:Service\Rdf\ObjectFromQuadsTest::testLanguageMapCollectsEveryTag

#### Scenario: Plain string picks one
- GIVEN `name` is a plain string and the register language is `nl`
- WHEN the body carries `"Anna"@nl` and `"Anne"@en`
- THEN `name` is `Anna` and the report drops `"Anne"@en` with reason `language not stored`
- @e2e exclude a mapping rule with no screen; asserted by phpunit:Service\Rdf\ObjectFromQuadsTest::testPlainStringPicksRequestedLanguage

### Requirement: Subject IRIs MUST map to identity without inventing one

A subject whose IRI matches the instance's own document pattern, with or without `#this`, and names an existing UUID MUST be an update of that object. A blank node, a foreign IRI, or an own-pattern IRI with an unknown UUID MUST be a create with a minted UUID; a foreign IRI MUST be kept as `or:sameAs` on the document so a second import of the same document updates instead of duplicating. A relation value that is an own-pattern IRI (either form) MUST be reduced to the UUID; a foreign IRI MUST be kept as a URL string. An `rdf:List` value MUST be unrolled in list order with a `note` row.

#### Scenario: Re-import is idempotent
- GIVEN a Turtle file with subject `<https://data.example.org/p/1>` imported once
- WHEN the same file is imported again
- THEN the report shows one `updated` and zero `created`
- @e2e exclude an identity rule with no screen; asserted by phpunit:Service\Rdf\TypeDispatcherTest::testForeignIriMatchesOrSameAsOnSecondImport

#### Scenario: Relation to a local object
- WHEN the body relates the subject to `<{base}/api/objects/personen/adres/{uuid}#this>` or to the same IRI without `#this`
- THEN the saved relation property holds that UUID in both cases
- @e2e exclude a mapping rule with no screen; asserted by phpunit:Service\Rdf\ObjectFromQuadsTest::testOwnIriReducesToUuidWithOrWithoutFragment

### Requirement: Blank nodes MUST land in nested properties or be created on request through the engine

A blank node that is the object of a `type: object` property MUST be inlined as the nested value. With `createRelated=true`, a typed blank node or typed foreign subject that is the object of a relation MUST be matched against the schemas of every register; when exactly one schema declares the class and the engine lets the caller create there, it MUST be created first through `ObjectService` and linked (a cross-register relation stored as the related document URL); when the engine refuses, the row MUST be `dropped` with reason `engine refused create in <register>/<schema>`; when several registers declare the class the row MUST be `dropped` with reason `ambiguous target`. Without `createRelated` the relation MUST be a `dropped` row with reason `related subject not created (createRelated is false)`. An untyped blank node with no nested property to land in MUST be a `dropped` row. The adapter MUST NOT decide the right itself.

#### Scenario: Nested object from a blank node
- GIVEN `adres` is a `type: object` property with `straat` and `plaats`
- WHEN the body has `<s> <adres> [ <straat> "Kerkstraat" ; <plaats> "Delft" ] .`
- THEN the saved `adres` is `{"straat": "Kerkstraat", "plaats": "Delft"}`
- @e2e exclude a mapping rule with no screen; asserted by phpunit:Service\Rdf\ObjectFromQuadsTest::testBlankNodeInlinesIntoNestedObject

#### Scenario: Related subject created in another register
- GIVEN `organisatie` relates to schema `organisatie` in register `relaties`, and the engine lets the caller create there
- WHEN the body has `<s> <organisatie> _:o . _:o a <OrgClass> ; <naam> "Gemeente Delft" .` with `createRelated=true`
- THEN the report shows two `created` rows naming both registers and the person's `organisatie` holds the organisation's document URL
- @e2e exclude a mapping rule with no screen; asserted by phpunit:Service\Rdf\RdfIngestServiceTest::testCreateRelatedCreatesAcrossRegisters

#### Scenario: Engine refuses the related create
- GIVEN the same body and a caller the engine refuses to create in `relaties`
- WHEN it is imported with `createRelated=true`
- THEN the person is created, the organisation is not, and the report has a `dropped` row `engine refused create in relaties/organisatie`
- @e2e exclude an access rule with no screen; asserted by phpunit:Service\Rdf\RdfIngestServiceTest::testCreateRelatedRespectsTheEngine

### Requirement: A register-level bulk ingest MUST dispatch subjects by type and report every outcome

`POST /api/ld/{register}/ingest/dry-run` and `POST /api/ld/{register}/ingest` (`NoAdminRequired`) MUST accept exactly one of a body with an RDF `Content-Type`, a multipart `file` or a `url` (fetched through `SafeFetchUrl` on every redirect hop, 8 MiB cap), MUST group quads by subject, MUST dispatch each subject to the schema of the register whose class IRIs (`implements`, `jsonld.type`, `x-rdf-class`, the zero-config term) include one of its `rdf:type` values, MUST report `skipped` for a subject no schema claims and `rdf_ambiguous_type` for one that several claim (unless `schema=` narrows), MUST ask the engine for the create or update right per subject before any write and fail the whole request with the JSON route's `403` when the engine refuses one, MUST write nothing in a dry run, and MUST return the report `{format, subjects, triples, created, updated, skipped, failed, dropped, notes, dryRun}` with `subjects` equal to `created + updated + skipped + failed`. The status MUST be `200` when no subject failed and `207` when any did. The existing record-import routes MUST accept `.ttl`, `.nt`, `.nq`, `.trig`, `.jsonld` and `.rdf` files for one schema.

#### Scenario: Mixed file, dry run
- GIVEN a Turtle file with 10 persons, 3 organisations and 1 subject of a type no schema declares
- WHEN it is posted to the dry run
- THEN nothing is written and the report has 13 `created` rows across two schemas, 1 `skipped` with the unknown types, and `subjects` 14
- @e2e exclude a bulk contract with no screen; asserted by phpunit:Controller\LinkedDataControllerIngestTest::testDryRunDispatchesAndWritesNothing

#### Scenario: Partial failure is 207
- WHEN the same file is imported and one organisation fails validation
- THEN the status is 207, `created` has 12 rows, `failed` has 1 with the validation error and the subject, and the 12 exist
- @e2e exclude a bulk contract with no screen; asserted by phpunit:Controller\LinkedDataControllerIngestTest::testPartialFailureIs207

#### Scenario: Rights asked per schema before writing
- GIVEN a caller the engine lets create persons but not organisations
- WHEN the file is imported
- THEN the status is 403 and no person was created
- @e2e exclude an access rule with no screen; asserted by phpunit:Controller\LinkedDataControllerIngestTest::testOneForbiddenSchemaFailsTheWholeRequestBeforeWrites

#### Scenario: Ingest from a URL
- WHEN `url=https://data.example.org/export.ttl` is given and the host resolves to a private address
- THEN the status is the `SafeFetchUrl` refusal and nothing was fetched
- @e2e exclude a security rule with no screen; asserted by phpunit:Controller\LinkedDataControllerIngestTest::testPrivateUrlIsRefused

#### Scenario: Import wizard shows the report
- GIVEN a signed-in user in the record import wizard
- WHEN they upload a `.ttl` file
- THEN the mapping step is skipped, the dry-run report shows the counts on top and the dropped rows expandable, the `createRelated` switch names the registers it would write to, and "Import" writes what the dry run showed
- @e2e tests/e2e/rdf-import-wizard.spec.ts

### Requirement: Large files MUST run as a background job on behalf of the uploader

A file over 8 MiB and up to 64 MiB MUST be stored and processed by a queued job that runs as the uploading user so the engine applies that user's rights, answering `202` with `{token, progressUrl}`; `GET /api/ld/ingest/progress/{token}` MUST return `{state, processed, total, report}` to that user only. A file over 64 MiB MUST answer `413 rdf_too_large`. Parsing MUST stream so the file is never held in memory at once.

#### Scenario: 20 MiB file
- WHEN a 20 MiB N-Triples file is posted to the import
- THEN the status is 202 with a token, and the progress route later returns `state: done` with the report
- @e2e exclude a background-job contract with no screen; asserted by phpunit:BackgroundJob\RdfIngestJobTest::testLargeFileRunsAsUploaderAndReports

#### Scenario: Someone else's token
- WHEN another user requests the progress route with that token
- THEN the status is 404
- @e2e exclude an access rule with no screen; asserted by phpunit:Controller\LinkedDataControllerIngestTest::testProgressTokenIsPerUser

### Requirement: RDF/XML ingest MUST be safe against external entities

The RDF/XML parser MUST run with external entity loading disabled and `LIBXML_NONET`, and a document with a DTD MUST be refused with `422 rdf_parse_failed`.

#### Scenario: XXE refused
- WHEN an RDF/XML body declares an external entity
- THEN the status is 422 and no file or network access happens
- @e2e exclude a security rule with no screen; asserted by phpunit:Service\Rdf\RdfParserRegistryTest::testRdfXmlRefusesExternalEntities
