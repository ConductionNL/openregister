# json-ld-output Specification (delta)

## MODIFIED Requirements

### Requirement: `@id` MUST be the canonical object URI

Each serialized object MUST carry `@id` set to the object's canonical URI (`ObjectEntity.uri`). When `uri` is unset, `@id` MUST fall back to the absolute URL of the object's `objects#show` route. The object's URN (per `urn-resource-addressing`) MUST be exposed as the `or:urn` term, not as `@id`. The `@id` IRI, the class and property IRIs of the derived context and the register IRI (`/api/ld/{register}`) MUST be stable across the RDF syntaxes of `rdf-serialisation`: the same object has the same `@id` in JSON-LD, Turtle, N-Triples, N-Quads, TriG and RDF/XML, and no syntax mints a different identifier.

#### Scenario: Canonical URI as @id
- GIVEN an object with `uri = 'https://nc.example.org/index.php/apps/openregister/api/objects/personen/persoon/550e8400'`
- WHEN it is serialized as JSON-LD
- THEN `@id` equals that URI
- AND `or:urn` carries the object's URN
- @e2e exclude a machine-readable representation with no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\JsonLd\JsonLdSerializerTest::testSingleObjectHappyPath

#### Scenario: Fallback @id from the show route
- GIVEN an object whose `uri` field is empty
- WHEN it is serialized as JSON-LD
- THEN `@id` is the absolute `objects#show` URL for its register, schema, and UUID
- @e2e exclude a machine-readable representation with no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\JsonLd\JsonLdSerializerTest::testMissingUriFallsBackToShowRoute

#### Scenario: The same IRI in every syntax
- GIVEN the same object
- WHEN it is requested as JSON-LD and as Turtle
- THEN the Turtle subject IRI equals the JSON-LD `@id`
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
