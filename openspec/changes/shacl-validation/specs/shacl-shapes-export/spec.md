---
status: proposed
---

# shacl-shapes-export Specification

## Purpose
Every OpenRegister schema has a SHACL shape a linked-data consumer can fetch: generated from its JSON Schema, unioned with the shapes attached to it, served at a dereferenceable URL that the object and context routes advertise, and importable again without loss.

## ADDED Requirements

### Requirement: A schema's shape is generated from its JSON Schema (REQ-SHX-001)

`ShapeGenerator` MUST produce one `sh:NodeShape` with IRI `/api/shapes/{register}/{schema}#Shape`, `sh:targetClass` the schema's class IRI, `rdfs:label` and `rdfs:comment` from title and description, and one `sh:property` per schema property mapping: term IRI to `sh:path`; `title` and `description` to `sh:name` and `sh:description`; membership of `required` to `sh:minCount 1`; a non-array to `sh:maxCount 1`; array `minItems` and `maxItems` to `sh:minCount` and `sh:maxCount`; `type` and `format` to `sh:datatype` (`string` `xsd:string`, `integer` `xsd:integer`, `number` `xsd:decimal`, `boolean` `xsd:boolean`, `date` `xsd:date`, `date-time` `xsd:dateTime`, `time` `xsd:time`, `duration` `xsd:duration`) or `format: uri` to `sh:nodeKind sh:IRI`; `enum` to `sh:in`; `pattern`, `minLength`, `maxLength` to the same terms; `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum` to `sh:minInclusive`, `sh:maxInclusive`, `sh:minExclusive`, `sh:maxExclusive`; a relation to `sh:nodeKind sh:IRI` and `sh:class` the target schema's class IRI; a nested object to `sh:node` with a nested shape; a translatable property to `sh:datatype rdf:langString` and `sh:uniqueLang true`; declared validation messages to `sh:message` per language. `sh:closed true` with `sh:ignoredProperties` of `rdf:type` and the `or:` metadata terms MUST be emitted only when `shacl.closedShape` is true. A constraint the generator cannot express MUST be listed under `or:notExpressed`.

#### Scenario: A person schema becomes a shape
- GIVEN a schema `persoon` with `givenName` (string, required, maxLength 100), `birthDate` (string, format date), `email` (string, format email, pattern), `address` (relation to schema `adres`) and `tags` (array of string, maxItems 5)
- WHEN `GET /api/shapes/personen/persoon` is called with `Accept: text/turtle`
- THEN the Turtle has one `sh:NodeShape` targeting the `persoon` class IRI with five property shapes: `givenName` `sh:minCount 1 ; sh:maxCount 1 ; sh:maxLength 100 ; sh:datatype xsd:string`, `birthDate` `sh:datatype xsd:date`, `email` `sh:pattern`, `address` `sh:nodeKind sh:IRI ; sh:class <adres class IRI>`, `tags` `sh:maxCount 5`
- AND `email`'s `format: email` is under `or:notExpressed` because no SHACL datatype exists for it
- @e2e exclude {machine-readable representation; asserted by phpunit:Service\Shacl\ShapeGeneratorTest::testPersonSchemaBecomesAShape (golden Turtle fixture)}

#### Scenario: Closed is opt-in
- GIVEN the same schema with `shacl.closedShape = true`
- WHEN the shape is generated
- THEN it carries `sh:closed true` and `sh:ignoredProperties` containing `rdf:type` and `or:register`
- @e2e exclude {generator option; asserted by phpunit:Service\Shacl\ShapeGeneratorTest::testClosedIsOptIn}

### Requirement: The shapes URL dereferences and is advertised (REQ-SHX-002)

`GET /api/shapes/{register}/{schema}` MUST serve the generated shape unioned with the attached slices, Turtle by default and JSON-LD by `Accept` or `_format`, with `ETag` and `Vary: Accept`. For an anonymous caller the schema MUST be published, else 404; for a signed-in caller the read right on the schema applies. Where an attached property shape and the generated one share a `sh:path`, the generator MUST NOT emit a constraint the slice already states for that path. `objects#show`, `objects#index` and `contexts#schema` MUST carry `Link: </api/shapes/{register}/{schema}>; rel="http://www.w3.org/ns/shacl#shapesGraph"`.

#### Scenario: The object response points at its shapes
- GIVEN a published schema
- WHEN an anonymous client GETs one of its objects
- THEN the response has a `Link` header with `rel="http://www.w3.org/ns/shacl#shapesGraph"` whose URL answers 200 with `text/turtle`
- @e2e exclude {HTTP header contract; asserted by phpunit:Controller\ShapesControllerTest::testLinkHeaderAndDereference}

#### Scenario: An unpublished schema is not visible anonymously
- GIVEN a schema that is not published
- WHEN an anonymous client GETs `/api/shapes/{register}/{schema}`
- THEN the response is 404
- @e2e exclude {auth posture; asserted by phpunit:Controller\ShapesControllerTest::testUnpublishedIs404ForAnonymous}

#### Scenario: Attached constraints are not duplicated
- GIVEN a schema whose attached slice states `sh:maxCount 1` on `postcode` and whose JSON Schema also makes `postcode` a scalar
- WHEN the shape is served
- THEN `postcode` appears with exactly one `sh:maxCount`
- @e2e exclude {union rule; asserted by phpunit:Service\Shacl\ShapeUnionTest::testNoDuplicateConstraintPerPath}

### Requirement: Attached slices can be downloaded and refreshed (REQ-SHX-003)

`GET /api/schemas/{id}/shacl/shapes/{shape}` MUST return one attached slice as Turtle or JSON-LD. `POST .../refresh` MUST refetch the source URL through the safe fetcher, re-slice, replace the slice in `configuration.shacl.shapes` through the schema update path and report `changed` by comparing the source sha256; a slice without a URL MUST answer 422 `shapes_no_source_url`.

#### Scenario: Refresh reports no change
- GIVEN an attached slice from a URL whose document has not changed
- WHEN refresh is called
- THEN the response is `{changed: false, sha256: <same>}`
- @e2e exclude {refresh rule; asserted by phpunit:Service\Shacl\ShapeAttachmentTest::testRefreshReportsNoChange}

### Requirement: A generated shape round-trips through the importer (REQ-SHX-004)

Importing the document served at `/api/shapes/{register}/{schema}` through the RDF importer MUST yield a schema whose properties, types, formats, `required`, enums, lengths, bounds and relations equal the source schema's, and whose attached slice holds exactly the constraints listed under `or:notExpressed` plus the slices that were attached to the source.

#### Scenario: Round trip of the person schema
- GIVEN the `persoon` schema of REQ-SHX-001
- WHEN its shapes document is imported as a new schema through the RDF importer
- THEN the new schema's `properties` and `required` equal the source's (golden comparison ignoring `title` casing and `x-source-format`)
- AND the new schema has one attached slice with `source.kind = imported`
- @e2e exclude {importer and generator golden; asserted by phpunit:Service\Shacl\RoundTripTest::testPersonSchemaRoundTrips}
