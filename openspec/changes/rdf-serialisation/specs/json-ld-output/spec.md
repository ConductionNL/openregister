# json-ld-output Specification (delta)

## MODIFIED Requirements

### Requirement: `@id` MUST be the object's thing IRI, distinct from its document IRI

Each serialized object MUST carry `@id` set to the thing IRI `{doc}#this`, where `{doc}` is the object's canonical document URI (`ObjectEntity.uri`, else the absolute URL of the object's `objects#show` route). The document `{doc}` MUST appear as its own node typed `foaf:Document` and `or:ObjectDocument`, carrying `foaf:primaryTopic` to the thing and the record metadata that `@self` held as `or:` terms (`or:register`, `or:schema`, `or:version`, `or:published`, `or:urn`, ...); the thing MUST carry `foaf:isPrimaryTopicOf` to the document and MUST NOT carry `or:` record metadata. The URN MUST remain the literal of `or:urn` on the document node, never an `@id`. There MUST be no configuration that restores the single-node output; `{doc}` and `{doc}#this` MUST both be accepted as the same object on input. The release notes of the release that ships this requirement and `docs/Features/json-ld.md` MUST call the `@id` change out as breaking for consumers that compare `@id` values, with a before and after example. The thing IRI MUST be the same in every RDF syntax of `rdf-serialisation`.

#### Scenario: Thing and document nodes
- GIVEN an object with `uri = 'https://nc.example.org/index.php/apps/openregister/api/objects/personen/persoon/550e8400'`
- WHEN it is serialized as JSON-LD
- THEN `@graph` holds a node with `@id` equal to that URI plus `#this` carrying the data properties and `@type`
- AND a node with `@id` equal to that URI, typed `foaf:Document` and `or:ObjectDocument`, carrying `foaf:primaryTopic` to the thing and `or:urn`
- @e2e exclude a machine-readable representation with no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\JsonLd\JsonLdSerializerTest::testThingAndDocumentNodes

#### Scenario: Fallback document IRI from the show route
- GIVEN an object whose `uri` field is empty
- WHEN it is serialized as JSON-LD
- THEN the document IRI is the absolute `objects#show` URL for its register, schema, and UUID and the thing IRI is that URL plus `#this`
- @e2e exclude a machine-readable representation with no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\JsonLd\JsonLdSerializerTest::testMissingUriFallsBackToShowRoute

#### Scenario: Relations point at things
- GIVEN a relation property holding the UUID of a local object
- WHEN the object is serialized
- THEN the relation value is the related object's document URL plus `#this`
- @e2e exclude a machine-readable representation with no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\JsonLd\JsonLdSerializerTest::testRelationRendersThingIri

#### Scenario: The break is written down
- GIVEN the release that ships the thing and document split
- WHEN its release notes and `docs/Features/json-ld.md` are read
- THEN both carry a "Breaking" paragraph naming the `#this` suffix, the stripped-fragment fetch that still works, and the new document node, with a before and after example
- @e2e exclude a documentation rule with no screen; asserted by phpunit:Docs\JsonLdBreakingNoteTest::testReleaseNotesAndDocsCarryTheBreakingParagraph (string presence)

#### Scenario: Old IRI form accepted on input
- GIVEN a PUT body whose subject is `{doc}` without `#this`
- WHEN it reaches the objects API
- THEN it updates that object
- @e2e exclude a compatibility rule with no screen; asserted by phpunit:Service\Rdf\TypeDispatcherTest::testDocumentIriAndThingIriAreTheSameObject

#### Scenario: The same IRI in every syntax
- GIVEN the same object
- WHEN it is requested as JSON-LD and as Turtle
- THEN the Turtle thing subject equals the JSON-LD `@id` and the Turtle document subject equals `{doc}`
- @e2e exclude a serialisation invariant with no screen; asserted by phpunit:Service\Rdf\RdfIsomorphismGoldenTest::testSubjectIriIsStableAcrossFormats

### Requirement: JSON-LD write support MUST be the RDF ingest path

Write endpoints (POST and PUT on objects) MUST accept `application/ld+json` request bodies through the `rdf-ingest` capability, with the schema context resolved locally and remote contexts refused. The behaviour of a write MUST remain unaffected by the `Accept` header a client sends: `Accept` chooses the response syntax only. RDF stores and SPARQL remain out of scope.

#### Scenario: Write verbs are unaffected by JSON-LD Accept headers
- GIVEN a valid plain-JSON object create request
- WHEN it is sent with `Accept: application/ld+json`
- THEN the create behaves exactly as without that header and the response body is the saved object as JSON-LD
- @e2e exclude an API write contract with no screen; asserted by phpunit:Controller\ObjectsControllerRdfIngestTest::testAcceptNeverChangesTheWrite

#### Scenario: JSON-LD request bodies are ingested
- GIVEN a PUT request with `Content-Type: application/ld+json` whose `@context` is the schema's own context URL
- WHEN it reaches the objects API
- THEN the body is expanded against the locally resolved context, mapped and saved as `rdf-ingest` specifies
- @e2e exclude an API write contract with no screen; asserted by phpunit:Controller\ObjectsControllerRdfIngestTest::testUpdateFromJsonLdResolvesOwnContextLocally
