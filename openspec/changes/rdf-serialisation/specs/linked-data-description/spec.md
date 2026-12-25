# linked-data-description Specification

## Purpose

Give every register one dereferenceable IRI that describes it as a dataset (VoID and DCAT), name its graph, link its vocabulary, shapes, formats and dump, and send `Link` headers on object reads so a linked-data client finds the context, the vocabulary and the alternate syntaxes without reading documentation. No Linked Data Platform conformance is claimed.

## ADDED Requirements

### Requirement: A register MUST have a dereferenceable description at `/api/ld/{register}`

`GET /api/ld/{register}` MUST return one node, the register IRI (the absolute URL of this route), typed `void:Dataset` and `dcat:Dataset`, in Turtle by default and in JSON-LD, N-Triples or RDF/XML by `_format` or `Accept`, with `406 not_acceptable` when `Accept` names no supported type. The node MUST carry `dcterms:title`, `dcterms:description`, `dcterms:identifier` (the slug), `dcterms:modified`, `dcterms:publisher` when the register has an organisation, `void:vocabulary` for every schema vocabulary IRI and declared `@vocab`, one `void:classPartition` per schema with `void:class` and `void:entities` counted through the caller's filtered query, `void:uriSpace`, `void:dataDump` the dump URL, and one `dcat:Distribution` per RDF format with `dcat:accessURL`, `dcat:mediaType` and `dcterms:format`. When every schema of the register is a GGM import of one release the node MUST carry `dcterms:conformsTo` that release IRI. The route MUST be `PublicPage` with `AnonRateLimit`, answer `404` to anonymous callers for a register without a published schema, and describe published schemas only to them.

#### Scenario: Register description as Turtle
- GIVEN a register `personen` with two readable schemas and 42 readable objects in one of them
- WHEN `GET /api/ld/personen` is requested with no `Accept`
- THEN the body is Turtle with `<registerIri> a void:Dataset, dcat:Dataset` and a `void:classPartition` whose `void:entities` is 42
- AND there is one `dcat:Distribution` per RDF format
- @e2e exclude a machine-readable document with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testRegisterDescriptionShape

#### Scenario: Counts follow the caller's rights
- GIVEN the same register where the caller may read only 10 of the 42 objects
- WHEN the description is requested
- THEN `void:entities` is 10
- @e2e exclude an access rule with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testEntityCountIsTheCallersCount

#### Scenario: Anonymous and unpublished
- GIVEN a register with no published schema
- WHEN an anonymous client requests its description
- THEN the status is 404
- @e2e exclude an access rule with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testAnonymousGets404WithoutPublishedSchema

#### Scenario: Not acceptable
- WHEN the description is requested with `Accept: text/csv`
- THEN the status is 406 with `error: not_acceptable` and the list of supported media types
- @e2e exclude an HTTP error contract with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testNotAcceptable

### Requirement: The register IRI MUST be the named graph of its quads

Every quad of an object of a register, in N-Quads and TriG, on `objects#show`, `objects#index`, the dump and the export, MUST name the register IRI (`/api/ld/{register}`) as its graph.

#### Scenario: Graph name on a single object
- WHEN an object is requested as N-Quads
- THEN every quad's fourth term is the register IRI
- @e2e exclude a serialisation rule with no screen; asserted by phpunit:Service\Rdf\QuadsFromJsonLdTest::testGraphIsTheRegisterIri

### Requirement: Object reads MUST send Link headers for context, vocabulary, shapes and alternates

`objects#show` and `objects#index` MUST send, in every representation (plain JSON included), `Link` headers: the schema context with `rel="http://www.w3.org/ns/json-ld#context"`, the vocabulary with `rel="describedby"` and `type="text/turtle"`, the shapes graph with `rel="http://www.w3.org/ns/shacl#shapesGraph"` when the `shacl-validation` capability serves one, and one `rel="alternate"` per RDF format with its `type`. `/api/ld/{register}` MUST send `rel="describedby"` to the register context, `rel="alternate"` per format and `rel="http://rdfs.org/ns/void#dataDump"` to the dump. No `rel="type"` link to an `ldp:` class MUST be sent.

#### Scenario: Link headers on a plain JSON read
- WHEN an object is requested with no `Accept`
- THEN the response has a `Link` header with the context (`rel="http://www.w3.org/ns/json-ld#context"`) and six `rel="alternate"` entries
- AND no `Link` names `http://www.w3.org/ns/ldp#`
- @e2e exclude an HTTP header contract with no screen; asserted by phpunit:Controller\ObjectsControllerRdfTest::testLinkHeadersOnPlainJson

### Requirement: Every IRI the instance emits MUST dereference with 200 in every supported syntax

The object IRI, the schema class and property IRIs (hash IRIs on the context URL) and the register IRI MUST all answer `200` to a GET with any supported RDF `Accept`, without a `303`. The URN MUST remain a literal (`or:urn`) and MUST NOT be used as a subject or object IRI.

#### Scenario: Follow your nose
- GIVEN an object's Turtle
- WHEN a client dereferences the subject IRI, its `rdf:type` IRI (without the fragment) and the register IRI named in `or:register`, each with `Accept: text/turtle`
- THEN each answers 200 with Turtle
- @e2e exclude a dereferencing contract with no screen; asserted by Newman tests/integration/openregister-rdf.postman_collection.json (folder "dereference")

### Requirement: OpenCatalogi MAY reference the register dataset instead of re-describing it

The register description MUST carry the dataset-level properties DCAT-AP-NL 3.0 requires of a `dcat:Dataset` (`dcterms:title`, `dcterms:description`, `dcterms:publisher`, `dcterms:identifier`, `dcterms:modified`, `dcat:distribution` with `dcat:accessURL` and `dcat:mediaType`) so a `dcat:Catalog` rendered elsewhere can list the register by `dcat:dataset <register IRI>`. OpenRegister MUST NOT render a `dcat:Catalog`.

#### Scenario: Dataset-level fields present
- GIVEN a register with a title, description and organisation
- WHEN its description is requested
- THEN every DCAT-AP-NL mandatory dataset property above is present and the node is not a `dcat:Catalog`
- @e2e exclude a machine-readable document with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testDcatApNlDatasetFields
