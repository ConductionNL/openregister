# rdf-serialisation Specification

## Purpose

Serve register objects and collections in Turtle, N-Triples, N-Quads, TriG, RDF/XML and JSON-LD from the existing object read routes, derived from the JSON-LD the instance already produces, under the same access control, with stable thing and document IRIs, caching headers and a streaming dump for whole registers. The serialisers are adapters on the magic engine: they read what the engine renders and decide no right of their own. Everything runs inside the PHP app; no sidecar.

## ADDED Requirements

### Requirement: Object reads MUST serve six RDF syntaxes by content negotiation and by `_format`

`GET /api/objects/{register}/{schema}/{id}` and `GET /api/objects/{register}/{schema}` MUST answer in Turtle (`text/turtle`), N-Triples (`application/n-triples`), N-Quads (`application/n-quads`), TriG (`application/trig`), RDF/XML (`application/rdf+xml`) or JSON-LD (`application/ld+json`) when the request asks for one by a `_format` query parameter (`turtle`, `ntriples`, `nquads`, `trig`, `rdfxml`, `jsonld`, with aliases `ttl`, `nt`, `nq`, `rdf`) or by the highest-weighted matching media type in `Accept`. `_format` MUST win over `Accept`. An unknown `_format` MUST answer `400` with `error: unknown_format` and the list of known keys. Without `_format`, an absent `Accept`, `application/json`, a wildcard or a header that names no supported type MUST leave the plain JSON response unchanged, byte for byte. Every RDF response MUST carry `Content-Type` with `charset=utf-8`, `Vary: Accept`, an `ETag` and the `Link` headers of `linked-data-description`.

#### Scenario: Object as Turtle by Accept
- GIVEN an object the user may read
- WHEN the user requests it with `Accept: text/turtle`
- THEN the status is 200 with `Content-Type: text/turtle; charset=utf-8` and `Vary: Accept`
- AND the body parses as Turtle and contains `<{doc}#this> rdf:type <classIri>` and `<{doc}> foaf:primaryTopic <{doc}#this>`, where `{doc}` is the request URL
- @e2e exclude content negotiation with no screen of its own; asserted by phpunit:Controller\ObjectsControllerRdfTest::testShowServesTurtleByAccept and Newman tests/integration/openregister-rdf.postman_collection.json

#### Scenario: Object as N-Triples by `_format`
- GIVEN the same object
- WHEN it is requested with `?_format=nt` and `Accept: application/json`
- THEN the response is `application/n-triples` and every line is one triple
- @e2e exclude content negotiation with no screen of its own; asserted by phpunit:Controller\ObjectsControllerRdfTest::testFormatParameterWinsOverAccept

#### Scenario: Unknown format
- WHEN an object is requested with `?_format=csvw`
- THEN the status is 400 with `error: unknown_format` and a `formats` list holding the six keys
- @e2e exclude an HTTP error contract with no screen; asserted by phpunit:Controller\ObjectsControllerRdfTest::testUnknownFormatIs400

#### Scenario: Plain JSON is unchanged
- GIVEN the same object
- WHEN it is requested without `_format` and with `Accept: text/csv` or no `Accept`
- THEN the response is byte for byte the plain JSON representation with its `@self` envelope
- @e2e exclude content negotiation with no screen; asserted by phpunit:Controller\ObjectsControllerRdfTest::testUnsupportedAcceptKeepsPlainJson

### Requirement: Every syntax MUST carry the same triples as the JSON-LD

The RDF of an object in any syntax MUST be derived from the object's JSON-LD document with the schema context inlined, and the quads obtained by parsing the Turtle, N-Triples, N-Quads, TriG or RDF/XML response MUST be isomorphic to the quads of the JSON-LD response, blank node labels aside. The output MUST hold two nodes per object: the thing `{doc}#this` with `rdf:type` and the data properties, and the document `{doc}` with `foaf:primaryTopic`, `foaf:Document`, `or:ObjectDocument` and the `or:` record metadata. Relation values MUST be thing IRIs: a UUID of a local object becomes `{related doc}#this`, an absolute URL stays as is, a local URN resolves to the thing IRI, an unresolvable URN becomes a blank node carrying `or:urn` and `or:unresolved true`. A file attached to the object MUST be a `schema:MediaObject` node whose IRI is the file's download URL. A property configured as a language map MUST serialise as language-tagged literals. `or:` metadata MUST be emitted unless `_meta=false` is given; the default is the same for every schema; the two `foaf:` links MUST stay with `_meta=false`.

#### Scenario: Turtle and JSON-LD are isomorphic
- GIVEN an object with a string, a date, a relation to a local object and a file
- WHEN it is serialised as JSON-LD and as Turtle, and both are parsed to quads
- THEN the two quad sets are isomorphic
- AND the relation's object is the related object's thing IRI and the file is a `schema:MediaObject` node
- @e2e exclude a serialisation invariant with no screen; asserted by phpunit:Service\Rdf\RdfIsomorphismGoldenTest::testEveryFormatMatchesJsonLd

#### Scenario: Metadata is on the document, data on the thing
- WHEN the object is serialised as N-Triples
- THEN every `https://openregister.app/ns#` predicate has `{doc}` as subject and every schema property has `{doc}#this` as subject
- @e2e exclude a serialisation rule with no screen; asserted by phpunit:Service\Rdf\QuadsFromJsonLdTest::testMetadataOnDocumentDataOnThing

#### Scenario: Metadata can be left out
- WHEN the object is requested with `?_format=turtle&_meta=false`
- THEN no triple has a predicate in the `https://openregister.app/ns#` namespace
- AND the data triples and the two `foaf:` links are unchanged
- @e2e exclude a serialisation option with no screen; asserted by phpunit:Service\Rdf\QuadsFromJsonLdTest::testMetaFalseStripsOrTerms

#### Scenario: Language map
- GIVEN a schema property `title` mapped with `"@container": "@language"` and an object holding `{"nl": "Vergunning", "en": "Permit"}`
- WHEN the object is serialised as N-Triples
- THEN it holds `"Vergunning"@nl` and `"Permit"@en` as objects of the `title` predicate
- @e2e exclude a serialisation rule with no screen; asserted by phpunit:Service\Rdf\QuadsFromJsonLdTest::testLanguageMapBecomesTaggedLiterals

### Requirement: Access control MUST be identical across every syntax

The RDF serialisers MUST consume the rendered object after RBAC, multitenancy, the published predicate and property-level security, and MUST NOT read objects through any other path. No class under `lib/Service/Rdf/` MUST reference a user id, a group or an authorization rule. A property the caller may not read MUST be absent from every syntax. An object the caller may not read MUST answer the same error in RDF as in JSON.

#### Scenario: Hidden property absent in Turtle
- GIVEN a property hidden from the caller by property-level RBAC
- WHEN the object is served as Turtle, N-Triples, N-Quads, TriG, RDF/XML and JSON-LD
- THEN no triple of any response has that property's predicate
- @e2e exclude an access rule with no screen; asserted by phpunit:Controller\ObjectsControllerRdfTest::testPropertyRbacAppliesToEveryFormat

#### Scenario: Forbidden object
- GIVEN an object the caller may not read
- WHEN it is requested with `Accept: text/turtle`
- THEN the status and error slug equal those of the plain JSON request
- @e2e exclude an access rule with no screen; asserted by phpunit:Controller\ObjectsControllerRdfTest::testForbiddenIsTheSameInRdf

#### Scenario: No own RBAC in the adapter
- WHEN the classes under `lib/Service/Rdf/` are scanned
- THEN none references `IUserSession`, `IGroupManager`, an authorization rule class or a user id parameter
- @e2e exclude an architecture rule with no screen; asserted by phpunit:Service\Rdf\NoOwnRbacTest::testAdapterAsksTheEngine

### Requirement: Collections MUST serialise as a container with a pagination node

A page of `objects#index` in an RDF syntax MUST contain every object of the page as thing and document nodes, the collection node (the collection URL) typed `ldp:BasicContainer` and `hydra:Collection` with `ldp:contains` each document IRI on the page, and one pagination node whose IRI is the request URL, typed `hydra:PartialCollectionView`, with `hydra:totalItems` and, when present, `hydra:next`, `hydra:previous`, `hydra:first` and `hydra:last`. In N-Quads and TriG every triple MUST be in the named graph whose IRI is the register IRI (`/api/ld/{register}`). The JSON-LD page keeps its `or:total`, `or:page` and `or:next` terms.

#### Scenario: Page as TriG
- GIVEN a schema with 250 readable objects and `_limit=100`
- WHEN the first page is requested with `Accept: application/trig`
- THEN the body holds one graph block named by the register IRI with 100 thing nodes, 100 document nodes and 100 `ldp:contains` triples
- AND the pagination node has `hydra:totalItems 250` and a `hydra:next` IRI with `_page=2`
- @e2e exclude a serialisation rule with no screen; asserted by phpunit:Controller\ObjectsControllerRdfTest::testIndexAsTrigHasRegisterGraphAndNextLink

### Requirement: RDF responses MUST be cacheable with ETag

Every RDF response of `objects#show` MUST carry a weak `ETag` derived from the object UUID, its version, the format and the schema context's ETag, and MUST answer `304` without a body to a matching `If-None-Match`. Collection pages MUST carry a weak `ETag` over the page's UUID and version pairs and the format. `Cache-Control` MUST be `private, max-age=0, must-revalidate` for signed-in callers and `public, max-age=300` for anonymous reads of published objects.

#### Scenario: Conditional GET on a Turtle object
- GIVEN a client that fetched an object as Turtle and kept its `ETag`
- WHEN it repeats the request with `If-None-Match` and neither the object nor the schema changed
- THEN the status is 304 with no body
- @e2e exclude an HTTP caching rule with no screen; asserted by phpunit:Controller\ObjectsControllerRdfTest::testConditionalGetReturns304

#### Scenario: Schema change invalidates
- GIVEN the same client
- WHEN the schema's `jsonld` mapping changes and the request is repeated with the old `ETag`
- THEN the status is 200 with a new `ETag`
- @e2e exclude an HTTP caching rule with no screen; asserted by phpunit:Controller\ObjectsControllerRdfTest::testSchemaChangeChangesEtag

### Requirement: A register dump MUST stream in bounded memory and be closed to anonymous callers by default

`GET /api/ld/{register}/dump` MUST stream every object of the register the engine lets the caller read, filtered as `objects#index` filters (including `schema=` and property filters), in N-Quads (default), TriG, N-Triples or Turtle, page by page with one writer, so that peak memory does not grow with the number of objects. It MUST set `Content-Disposition: attachment` and no `Content-Length`. `jsonld` and `rdfxml` MUST be refused with `400 format_not_streamable`. The signed-in export `GET /api/objects/{register}/{schema}/export?format=turtle|ntriples|nquads|trig` MUST write through the same streamer and record the export as today. An anonymous caller MUST receive `404` unless the register's `configuration.linkedData.anonymousDump` is `true` (default `false`), and then published objects only.

#### Scenario: Ten thousand objects stream
- GIVEN a register with 10,000 readable objects
- WHEN the dump is requested as N-Quads
- THEN the response streams until the last object and peak memory stays under the baseline plus 128 MiB
- AND every quad names the register IRI as its graph
- @e2e exclude a streaming and memory rule with no screen; asserted by phpunit:Service\Rdf\RegisterDumpStreamerTest::testTenThousandObjectsStreamInBoundedMemory

#### Scenario: Non-streamable format refused
- WHEN the dump is requested with `_format=rdfxml`
- THEN the status is 400 with `error: format_not_streamable` and the list `nquads, trig, ntriples, turtle`
- @e2e exclude an HTTP error contract with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testDumpRefusesRdfXml

#### Scenario: Anonymous dump is off by default
- GIVEN a register with published objects and no `linkedData.anonymousDump` setting
- WHEN an anonymous client requests the dump
- THEN the status is 404
- @e2e exclude an access rule with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testAnonymousDumpIs404ByDefault

#### Scenario: Anonymous dump switched on
- GIVEN the same register with `linkedData.anonymousDump = true`
- WHEN an anonymous client requests the dump
- THEN the status is 200 and only published objects are in the stream
- @e2e exclude an access rule with no screen; asserted by phpunit:Controller\LinkedDataControllerTest::testAnonymousDumpServesPublishedOnlyWhenOn

#### Scenario: Register settings switch
- GIVEN a signed-in user who may edit a register
- WHEN they open the register settings
- THEN they see "Allow anonymous linked-data dump", off, and turning it on saves `linkedData.anonymousDump = true`
- @e2e tests/e2e/register-anonymous-dump-switch.spec.ts

#### Scenario: Export menu offers RDF
- GIVEN a signed-in user on an object list
- WHEN they open the export dialog
- THEN Turtle, N-Triples, N-Quads and TriG are offered beside CSV, Excel and JSON, each with one line of help
- AND choosing Turtle downloads a `.ttl` file that parses
- @e2e tests/e2e/rdf-export.spec.ts

### Requirement: RDF support MUST run without a sidecar

Every parser, serialiser and mapper of this capability MUST be a PHP class in the app's Composer dependencies (`sweetrdf/easyrdf`, `sweetrdf/json-ld`, `pietercolpaert/hardf`) or in `lib/`. The app MUST NOT require an ExApp, an external service, a triple store or a SPARQL endpoint for any RDF read or write, and no RDF class MUST open a network connection except the ingest-by-URL fetch through `SafeFetchUrl`.

#### Scenario: Fresh install serves Turtle
- GIVEN a fresh Nextcloud with only OpenRegister installed and no outbound network
- WHEN an object is requested as Turtle
- THEN the response is 200
- @e2e exclude an installation constraint; asserted by phpunit:Service\Rdf\NoSidecarTest::testSerialisersNeedNoNetwork (fake HTTP client that fails on every call)
