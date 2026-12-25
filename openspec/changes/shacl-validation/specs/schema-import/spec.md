## ADDED Requirements

### Requirement: The RDF importer maps every expressible SHACL Core constraint (REQ-SIE-020)

When shapes are present, the RDF importer MUST map each property shape's constraints to JSON Schema within OpenRegister's guard rails: `sh:minCount ≥ 1` to `required`; `sh:maxCount 1` to a scalar and `sh:maxCount n > 1` to an array with `maxItems n`; `sh:minCount n > 1` to an array with `minItems n`; `sh:datatype` to type and format per `XsdDatatypeMap` with an unsupported format written as `x-source-format`; `sh:nodeKind sh:IRI` to `string` with `format: uri`; `sh:in` of literals to `enum`; `sh:hasValue` to `enum [value]` when no other `sh:in` exists; `sh:pattern` to `pattern` when PCRE-compatible and `sh:flags` is absent or `i`; `sh:minLength` and `sh:maxLength` to the same; `sh:minInclusive`, `sh:maxInclusive`, `sh:minExclusive`, `sh:maxExclusive` on numeric datatypes to `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`; `sh:class` or `sh:node` on an IRI path to a relation through the reference plan; `sh:or` of datatypes to the first member with `x-source-alternatives`; `sh:name` and `sh:description` to `title` and `description`. No type union MUST ever be written.

#### Scenario: A GGM property with range and cardinality
- GIVEN a shapes graph with `sh:path ggm:huisnummer ; sh:datatype xsd:integer ; sh:minInclusive 1 ; sh:maxInclusive 99999 ; sh:minCount 1 ; sh:maxCount 1`
- WHEN the class is imported
- THEN the property `huisnummer` is `{"type": "integer", "minimum": 1, "maximum": 99999}` and is in `required`
- @e2e exclude {importer mapping; asserted by phpunit:Service\SchemaImport\Rdf\RdfShapePropertyTest::testRangeAndCardinality}

#### Scenario: A multi-valued property becomes an array
- GIVEN `sh:path ggm:telefoon ; sh:datatype xsd:string ; sh:minCount 1 ; sh:maxCount 3`
- WHEN imported
- THEN `telefoon` is `{"type": "array", "items": {"type": "string"}, "minItems": 1, "maxItems": 3}`
- @e2e exclude {importer mapping; asserted by phpunit:Service\SchemaImport\Rdf\RdfShapePropertyTest::testMultiValuedBecomesArray}

### Requirement: What JSON Schema cannot express is kept as an attached shape (REQ-SIE-021)

A constraint the importer cannot express, or expresses only partly (`sh:datatype` exactness, `sh:hasValue`, `sh:or` alternatives, `sh:and`, `sh:not`, `sh:xone`, `sh:qualifiedValueShape`, `sh:closed`, `sh:equals`, `sh:disjoint`, `sh:lessThan`, `sh:lessThanOrEquals`, `sh:uniqueLang`, `sh:languageIn`, `sh:sparql`, non-PCRE patterns, non-numeric bounds, a `sh:severity` other than Violation, `sh:message`, `sh:deactivated`), MUST be kept by attaching the shapes slice of the class to the imported schema's `configuration.shacl.shapes` with `source.kind = imported` and the source provenance, and the schema's mode MUST become `enforce` unless the person chose `warn` in the wizard. The preview MUST list per property which constraints became JSON Schema and which stay as a shape. Nothing in SHACL Core MUST be dropped without appearing in the preview.

#### Scenario: sh:xone is kept, not dropped
- GIVEN a class shape with `sh:xone ( [ sh:property [ sh:path ggm:bsn ; sh:minCount 1 ] ] [ sh:property [ sh:path ggm:kvk ; sh:minCount 1 ] ] )`
- WHEN the class is previewed and imported
- THEN the preview shows `sh:xone` tagged "shape", the imported schema has neither `bsn` nor `kvk` in `required`, and the attached slice contains the `sh:xone`
- AND an object with both `bsn` and `kvk` is refused in `enforce` with one `sh:XoneConstraintComponent` result
- @e2e exclude {importer and validator together; asserted by phpunit:Service\SchemaImport\Rdf\RdfShapeMapperTest::testXoneIsKeptAsShape}

#### Scenario: The datatype is kept beside the mapped type
- GIVEN `sh:path ggm:oppervlakte ; sh:datatype xsd:decimal`
- WHEN imported
- THEN the property is `{"type": "number"}` and the attached slice still states `sh:datatype xsd:decimal`
- @e2e exclude {importer rule; asserted by phpunit:Service\SchemaImport\Rdf\RdfShapeMapperTest::testDatatypeIsKeptBesideType}

### Requirement: The GGM preset attaches the release shapes (REQ-SIE-022)

Importing a class from the `ggm` preset MUST fetch `Linked Data-shapes.ttl` of the chosen release once (cached per release through the fetcher's file path), slice it for the class and attach the slice with `source.kind = provider`, `version` the release tag and `license` EUPL-1.2, unless the person unticks "Attach shapes" in the wizard. The schema's `shacl.mode` MUST become `enforce`, with `warn` offered in the wizard. When the target schema already holds objects, the wizard MUST run the whole-table dry run of REQ-SHV-018 and offer "Continue and accept invalid objects" before the import runs.

#### Scenario: Import Nummeraanduiding from GGM v3.0.0
- GIVEN the `ggm` preset at release v3.0.0
- WHEN `Nummeraanduiding` is imported with "Attach shapes" ticked
- THEN `configuration.shacl.shapes` has one slice whose `targetIris` contains `https://lod.gemeentelijkgegevensmodel.nl/def/Nummeraanduiding`, `source.version` is `v3.0.0`, and `shacl.mode` is `enforce`
- AND the Shapes tab shows it
- @e2e tests/e2e/ci/shacl-ggm-import.spec.ts

#### Scenario: A second class of the same release does not refetch
- GIVEN `Nummeraanduiding` was imported from v3.0.0 in this hour
- WHEN `OpenbareRuimte` is imported from v3.0.0
- THEN the shapes file is read from the fetcher's file cache and no request to the GGM host is made
- @e2e exclude {fetcher cache rule; asserted by phpunit:Service\SchemaImport\GgmImporterTest::testShapesFileFetchedOncePerRelease}
