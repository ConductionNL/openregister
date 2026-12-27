# linked-data-description Specification

## Purpose

Give every register one dereferenceable IRI that describes it as a dataset (VoID and DCAT) and as an LDP Basic Container, name its graph, link its vocabulary, shapes, formats and dump; make objects LDP RDF Sources and schema collections paged LDP Basic Containers with create, replace and delete through the engine; and send `Link` headers on object reads so a linked-data client finds the context, the vocabulary and the alternate syntaxes without reading documentation. Thing IRIs are hash IRIs on the document IRI. The parts of LDP that are claimed are listed; everything else is not.

## ADDED Requirements

### Requirement: Things and documents MUST have distinct IRIs, joined by a hash

Every object MUST be identified by a thing IRI `{doc}#this` where `{doc}` is the object's document IRI (`ObjectEntity.uri`, else the absolute `objects#show` URL). The document IRI MUST answer `200` with a representation in every supported syntax; the thing IRI dereferences through the same request because the client strips the fragment. The schema class and property IRIs MUST stay hash IRIs on the context URL, and the register IRI `/api/ld/{register}` and the schema collection IRI `/api/objects/{register}/{schema}` MUST be information resources that answer `200`. No `303` MUST be issued. The URN MUST remain a literal (`or:urn` on the document node) and MUST NOT be used as a subject or object IRI. On input, `{doc}` and `{doc}#this` MUST be accepted as the same object.

#### Scenario: Follow your nose
- GIVEN an object's Turtle
- WHEN a client dereferences the thing IRI (fragment stripped), its `rdf:type` IRI (fragment stripped), its `foaf:isPrimaryTopicOf` document IRI and the register IRI named in the document's `or:register`, each with `Accept: text/turtle`
- THEN each answers 200 with Turtle and no response is a 303
- @e2e exclude a dereferencing contract with no screen; asserted by Newman tests/integration/openregister-rdf.postman_collection.json (folder "dereference")

#### Scenario: Old and new IRIs name the same object on input
- GIVEN a Turtle body whose subject is `{doc}` without `#this`
- WHEN it is PUT to that object
- THEN the object is updated, not duplicated
- @e2e exclude a compatibility rule with no screen; asserted by phpunit:Service\Rdf\TypeDispatcherTest::testDocumentIriAndThingIriAreTheSameObject

### Requirement: A register MUST have a dereferenceable description at `/api/ld/{register}`

`GET /api/ld/{register}` MUST return one node, the register IRI (the absolute URL of this route), typed `void:Dataset`, `dcat:Dataset` and `ldp:BasicContainer`, in Turtle by default and in JSON-LD, N-Triples or RDF/XML by `_format` or `Accept`, with `406 not_acceptable` when `Accept` names no supported type. The node MUST carry `dcterms:title`, `dcterms:description`, `dcterms:identifier` (the slug), `dcterms:modified`, `dcterms:publisher` when the register has an organisation, `ldp:contains` each schema collection IRI the caller may read, `void:vocabulary` for every schema vocabulary IRI and declared `@vocab`, one `void:classPartition` per schema with `void:class` and `void:entities` counted through the engine's filtered query for the caller, `void:uriSpace`, `void:dataDump` the dump URL when the caller may use it, and one `dcat:Distribution` per RDF format with `dcat:accessURL`, `dcat:mediaType` and `dcterms:format`. When every schema of the register is a GGM import of one release the node MUST carry `dcterms:conformsTo` that release IRI. The route MUST be `PublicPage` with `AnonRateLimit`, answer `404` to anonymous callers for a register without a published schema, and describe published schemas only to them.

#### Scenario: Register description as Turtle
- GIVEN a register `personen` with two readable schemas and 42 readable objects in one of them
- WHEN `GET /api/ld/personen` is requested with no `Accept`
- THEN the body is Turtle with `<registerIri> a void:Dataset, dcat:Dataset, ldp:BasicContainer`, two `ldp:contains` and a `void:classPartition` whose `void:entities` is 42
- AND there is one `dcat:Distribution` per RDF format
- @e2e exclude a machine-readable document with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testRegisterDescriptionShape

#### Scenario: Counts follow the caller's rights
- GIVEN the same register where the engine lets the caller read only 10 of the 42 objects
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

### Requirement: Objects MUST be LDP RDF Sources and collections paged LDP Basic Containers

An object document MUST answer `GET`, `HEAD` and `OPTIONS` with `Link: <http://www.w3.org/ns/ldp#Resource>; rel="type"` and `Link: <http://www.w3.org/ns/ldp#RDFSource>; rel="type"`, an `ETag`, `Allow` listing the verbs the engine grants the caller, and `Accept-Put` with the six RDF media types. A schema collection MUST answer with `Link` type headers `ldp:BasicContainer` and `ldp:Resource`, `Accept-Post` with the six media types, `Allow: GET, HEAD, OPTIONS, POST` (POST when the engine grants create), and a representation whose container node carries `ldp:contains` for the documents of the current page plus `hydra:` paging links. The register IRI MUST answer with the `ldp:BasicContainer` type link and `ldp:contains` its readable schema collections. `POST` to a schema collection with an RDF body MUST create one object through `ObjectService` and answer `201` with `Location: {doc}`; the body's subject MAY be `<>` or a blank node; a `Slug` header MUST be passed to the engine as the proposed slug when the schema has a slug property and ignored otherwise. `PUT` to a document MUST replace through `ObjectService::update()`, honour `If-Match` (`412` on mismatch) and accept its absence. `DELETE` MUST go through the engine's delete; the IRI MUST answer `410` while the object is in the trash and `404` after purge. Every `4xx` on a container POST or a document PUT MUST carry `Link: <{vocabulary URL}>; rel="http://www.w3.org/ns/ldp#constrainedBy"`. The app MUST NOT send `Prefer`-dependent representations, MUST NOT implement `ldp:DirectContainer`, `ldp:IndirectContainer`, `ldp:NonRDFSource` or `PATCH`, and MUST document that containment is paged.

#### Scenario: Container headers and containment
- GIVEN a schema collection with 250 readable objects
- WHEN it is requested with `Accept: text/turtle`
- THEN the `Link` headers name `ldp:BasicContainer` and `ldp:Resource`, `Accept-Post` lists the six media types, and the body has 100 `ldp:contains` triples and a `hydra:next` link
- @e2e exclude an HTTP header contract with no screen; asserted by phpunit:Controller\ObjectsControllerLdpTest::testContainerHeadersAndPagedContainment

#### Scenario: LDP create
- GIVEN a caller the engine lets create in schema `persoon`
- WHEN they POST `<> a <C> ; <name> "Anna" .` as Turtle to the collection with `Slug: anna`
- THEN the status is 201 with `Location` equal to the new document IRI, the object exists through the JSON API, and its slug is `anna` when the schema has a slug property
- @e2e exclude an API write contract with no screen; asserted by phpunit:Controller\ObjectsControllerLdpTest::testPostCreatesMemberWithLocationAndSlug

#### Scenario: If-Match mismatch
- GIVEN an object with a known `ETag`
- WHEN a PUT arrives with a different `If-Match`
- THEN the status is 412 and the object is unchanged
- @e2e exclude an HTTP contract with no screen; asserted by phpunit:Controller\ObjectsControllerLdpTest::testIfMatchMismatchIs412

#### Scenario: Delete then Gone
- WHEN an object is deleted through `DELETE` and then requested
- THEN the delete is 204, the GET is 410 while the object is in the trash, and 404 after purge
- @e2e exclude an HTTP contract with no screen; asserted by phpunit:Controller\ObjectsControllerLdpTest::testDeleteThenGoneThenNotFound

#### Scenario: Options on a document
- WHEN `OPTIONS` is sent to a document the caller may update but not delete
- THEN `Allow` is `GET, HEAD, OPTIONS, PUT` and the two `ldp:` type links are present
- @e2e exclude an HTTP contract with no screen; asserted by phpunit:Controller\ObjectsControllerLdpTest::testOptionsAllowFollowsTheEngine

#### Scenario: Constrained-by on a failed write
- WHEN a POST fails validation
- THEN the response carries `Link: <{vocabulary URL}>; rel="http://www.w3.org/ns/ldp#constrainedBy"`
- @e2e exclude an HTTP contract with no screen; asserted by phpunit:Controller\ObjectsControllerLdpTest::testConstrainedByOnValidationError

#### Scenario: Not implemented parts answer as such
- WHEN a binary body is POSTed to a collection, or `PATCH` is sent to a document
- THEN the status is 415 for the binary and 405 for PATCH, and `Allow` does not list PATCH
- @e2e exclude an HTTP contract with no screen; asserted by phpunit:Controller\ObjectsControllerLdpTest::testUnclaimedLdpPartsRefuse

### Requirement: Object reads MUST send Link headers for context, vocabulary, shapes and alternates

`objects#show` and `objects#index` MUST send, in every representation (plain JSON included), `Link` headers: the LDP type links above, the schema context with `rel="http://www.w3.org/ns/json-ld#context"`, the vocabulary with `rel="describedby"` and `type="text/turtle"`, the shapes graph with `rel="http://www.w3.org/ns/shacl#shapesGraph"` when the `shacl-validation` capability serves one, and one `rel="alternate"` per RDF format with its `type`. `/api/ld/{register}` MUST send `rel="describedby"` to the register context, `rel="alternate"` per format and `rel="http://rdfs.org/ns/void#dataDump"` to the dump when the caller may use it.

#### Scenario: Link headers on a plain JSON read
- WHEN an object is requested with no `Accept`
- THEN the response has `Link` headers with the two `ldp:` types, the context (`rel="http://www.w3.org/ns/json-ld#context"`) and six `rel="alternate"` entries
- @e2e exclude an HTTP header contract with no screen; asserted by phpunit:Controller\ObjectsControllerRdfTest::testLinkHeadersOnPlainJson

### Requirement: OpenCatalogi MAY reference the register dataset instead of re-describing it

The register description MUST carry the dataset-level properties DCAT-AP-NL 3.0 requires of a `dcat:Dataset` (`dcterms:title`, `dcterms:description`, `dcterms:publisher`, `dcterms:identifier`, `dcterms:modified`, `dcat:distribution` with `dcat:accessURL` and `dcat:mediaType`) so a `dcat:Catalog` rendered elsewhere can list the register by `dcat:dataset <register IRI>`. OpenRegister MUST NOT render a `dcat:Catalog`.

#### Scenario: Dataset-level fields present
- GIVEN a register with a title, description and organisation
- WHEN its description is requested
- THEN every DCAT-AP-NL mandatory dataset property above is present and the node is not a `dcat:Catalog`
- @e2e exclude a machine-readable document with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testDcatApNlDatasetFields
