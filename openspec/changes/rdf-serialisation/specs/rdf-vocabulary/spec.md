# rdf-vocabulary Specification

## Purpose

Serve a schema, and a register's set of schemas, as an RDFS/OWL vocabulary at the IRIs the JSON-LD context already uses, link it to the SHACL shapes graph, and keep the class and property IRIs of an imported vocabulary (GGM, schema.org, any Turtle) on the objects so the round trip through `schema-import` closes.

## ADDED Requirements

### Requirement: The context URL MUST serve the schema as RDFS/OWL when negotiated as RDF

`GET /api/contexts/{register}/{schema}` MUST keep answering the JSON-LD context document by default and MUST answer the schema's vocabulary when `_format` or `Accept` asks for Turtle, N-Triples, RDF/XML, or for JSON-LD with `_as=vocabulary`. The vocabulary MUST contain: one class, typed `rdfs:Class` and `owl:Class`, whose IRI is the schema's class IRI (the `@type` of its objects) with `rdfs:label` from the schema title and `rdfs:comment` from its description; one property per schema property, typed `rdf:Property` and `owl:DatatypeProperty` (or `owl:ObjectProperty` for a relation), with `rdfs:domain` the class, `rdfs:range` the XSD datatype derived from the property's type and format (or the related schema's class) and `rdfs:label`, `rdfs:comment` from title and description; `rdfs:subClassOf` for every `allOf` parent that is a local schema; `rdfs:isDefinedBy` the vocabulary IRI on every term the schema defines itself. When `configuration['x-rdf-class']` or `configuration.implements` names IRIs the schema did not mint, the class MUST carry `owl:equivalentClass` to each and `dcterms:conformsTo` to `importSource.upstream.iri` (or `url`). Access and caching (`ETag`, anonymous access for published schemas, 404 for unknown slugs) MUST equal the context document's.

#### Scenario: Zero-config schema as Turtle
- GIVEN a schema `persoon` with properties `name` (string) and `birthDate` (string, format `date`) and no `jsonld` configuration
- WHEN its context URL is requested with `Accept: text/turtle`
- THEN the body declares `<contextUrl#persoon> a rdfs:Class, owl:Class` and `<contextUrl#birthDate> a rdf:Property, owl:DatatypeProperty ; rdfs:domain <contextUrl#persoon> ; rdfs:range xsd:date`
- @e2e exclude a machine-readable document with no screen; asserted by phpunit:Service\Rdf\SchemaVocabularyBuilderTest::testZeroConfigVocabulary

#### Scenario: Default stays the context document
- WHEN the same URL is requested without `_format` and with `Accept: application/ld+json` or no `Accept`
- THEN the body is byte for byte the context document served before this change
- @e2e exclude content negotiation with no screen; asserted by phpunit:Controller\ContextsControllerTest::testDefaultIsStillTheContextDocument

#### Scenario: Imported vocabulary is linked
- GIVEN a schema imported from GGM with `x-rdf-class` set and `importSource.upstream.iri` recorded
- WHEN its vocabulary is requested
- THEN the class carries `owl:equivalentClass <ggm class IRI>` and `dcterms:conformsTo <release IRI>`
- AND every property mapped in `jsonld.properties` has the mapped IRI and no local hash IRI
- @e2e exclude a machine-readable document with no screen; asserted by phpunit:Service\Rdf\SchemaVocabularyBuilderTest::testImportedSchemaLinksToItsSource

#### Scenario: Register vocabulary
- WHEN `GET /api/contexts/{register}` is requested as N-Triples
- THEN the body is the union of the vocabularies of the schemas the caller may read, with `or:` and `xsd:` declared once
- @e2e exclude a machine-readable document with no screen; asserted by phpunit:Controller\ContextsControllerTest::testRegisterVocabularyIsTheUnion

### Requirement: The vocabulary MUST round-trip through the schema importer

A vocabulary exported as Turtle from a schema MUST, when imported through the `rdf` dialect of `schema-import` into another register, produce a schema whose properties, types, formats, required list and relations equal the original's, and whose `configuration['x-rdf-class']` equals the original class IRI. The vocabulary MUST therefore emit the cardinality and constraints the importer reads from SHACL by referencing the shapes graph (`Link` header `rel="http://www.w3.org/ns/shacl#shapesGraph"` and `void:` triple), and MUST emit `required` as `owl:minCardinality 1` restrictions when no shapes graph is available.

#### Scenario: Export, import, compare
- GIVEN a schema with a required string, an optional date, an enum and a relation
- WHEN its vocabulary (with its shapes graph when the `shacl-validation` capability is present) is imported as a new schema
- THEN the new schema's `properties` and `required` equal the original's and `x-rdf-class` is the original class IRI
- @e2e exclude a round-trip invariant with no screen; asserted by phpunit:Service\Rdf\VocabularyRoundTripTest::testExportImportIsIdentity

### Requirement: `@type` MUST fall back to the imported class IRI

`JsonLdContextService::getTypeForSchema()` MUST return, in order, `configuration.jsonld.type`, else `configuration['x-rdf-class']`, else the schema slug term. `getImplementedTypes()` MUST be unchanged.

#### Scenario: GGM import gets the GGM class as @type
- GIVEN a schema with `x-rdf-class` set and no `jsonld.type`
- WHEN one of its objects is serialised
- THEN `@type` equals the `x-rdf-class` IRI
- @e2e exclude a serialisation rule with no screen; asserted by phpunit:Service\JsonLd\JsonLdContextServiceTest::testTypeFallsBackToXRdfClass

#### Scenario: Explicit type still wins
- GIVEN a schema with both `jsonld.type` and `x-rdf-class`
- WHEN its objects are serialised
- THEN `@type` equals `jsonld.type`
- @e2e exclude a serialisation rule with no screen; asserted by phpunit:Service\JsonLd\JsonLdContextServiceTest::testJsonLdTypeBeatsXRdfClass

### Requirement: Property mappings MUST accept term definitions with a container

`configuration.jsonld.properties[<name>]` MUST accept, beside an IRI string, an object with `@id` (an absolute IRI or a term resolvable against `@vocab`) and optionally `@container` (`@language` or `@set`) and `@type`. `validateMapping()` MUST reject any other `@container` and any object without `@id` with `400`. The derived context MUST emit the object form as the term definition.

#### Scenario: Language container accepted
- WHEN a schema is saved with `jsonld.properties.title = {"@id": "https://schema.org/name", "@container": "@language"}`
- THEN the save succeeds and the derived context defines `title` with that container
- @e2e exclude schema validation with no screen; asserted by phpunit:Service\JsonLd\JsonLdContextServiceTest::testObjectTermDefinitionWithLanguageContainer

#### Scenario: Unknown container rejected
- WHEN a schema is saved with `"@container": "@index"`
- THEN the request fails with 400 and the stored configuration is unchanged
- @e2e exclude schema validation with no screen; asserted by phpunit:Controller\SchemasControllerJsonLdMappingTest::testUnknownContainerIsRejected

### Requirement: GGM schemas MUST serialise GGM-conformant RDF

An object of a schema whose `importSource.provider` is `ggm` MUST serialise with the GGM class IRI as `@type`, the GGM property IRI for every property the importer mapped, `dcterms:conformsTo` the release IRI on the thing node, `or:` record metadata on the document node only (the default `_meta` is the same for every schema; `_meta=false` removes it), and every locally added property under the schema's own hash IRI (marked `rdfs:isDefinedBy` the schema vocabulary in the vocabulary document). The GGM importer MUST write a `jsonld.properties` entry for every property it maps.

#### Scenario: GGM object in Turtle
- GIVEN a schema imported from a GGM release diagram and an object of it
- WHEN the object is requested as Turtle
- THEN every predicate whose subject is the thing node is a GGM IRI, `dcterms:conformsTo`, `foaf:isPrimaryTopicOf` or `rdf:type`
- AND `@type` is the GGM class IRI
- AND with `_meta=false` no `https://openregister.app/ns#` predicate remains
- @e2e exclude a serialisation profile with no screen; asserted by phpunit:Service\Rdf\GgmProfileTest::testGgmObjectUsesOnlyGgmTerms (fixture: one real GGM v3 diagram)

#### Scenario: Local extension is visible
- GIVEN the same schema with a locally added property `intern`
- WHEN the object and the vocabulary are requested
- THEN `intern` appears under the schema's hash IRI and the vocabulary marks it `rdfs:isDefinedBy <schema vocabulary>`
- @e2e exclude a serialisation profile with no screen; asserted by phpunit:Service\Rdf\GgmProfileTest::testLocalPropertyIsMarkedLocal

### Requirement: The schema page MUST show its linked-data identity

The schema detail page MUST show a "Linked data" panel with the class IRI, a link to the vocabulary (Turtle), a link to the shapes graph when available, and a copy button that copies a `curl` line fetching one object as Turtle.

#### Scenario: Panel on the schema page
- GIVEN a signed-in user on a schema's detail page
- WHEN they open the "Linked data" panel
- THEN they see the class IRI and the vocabulary link, and the copy button puts a `curl ... -H 'Accept: text/turtle'` line on the clipboard
- @e2e tests/e2e/schema-linked-data-panel.spec.ts
