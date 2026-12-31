---
status: proposed
---

# shacl-validation Specification

## Purpose
Validate register objects against SHACL shapes inside OpenRegister, in PHP, without a sidecar, as an adapter on the magic engine's write path: the engine does the data and RBAC handling, the adapter owns no table and reads related objects only through the engine. Shapes slices live in the schema's configuration with provenance, a per-schema mode (`enforce` once shapes are attached) decides whether a violation refuses a write, every switch into enforce runs the schema's SHACL quality audit, invalid objects are found and fixed on the existing Data quality page (SHACL is a quality rule type), every run yields a W3C validation report mapped onto the existing error model, and the full SHACL Core is covered. SHACL-SPARQL is a separate requirement conditional on the SPARQL engine adapter of `sparql-endpoint`.

## ADDED Requirements

### Requirement: A schema carries SHACL shapes with provenance (REQ-SHV-001)

A schema MUST be able to carry zero or more attached shapes slices in `configuration.shacl.shapes`, with no table of their own. A slice MUST be attachable from an uploaded or pasted Turtle or JSON-LD document, from a URL fetched through the safe fetcher, or from a schema provider reference, through the normal schema update path. Only the shapes reachable from the shape that targets the schema's class MUST be stored, together with the source document's sha256, URL, version, licence, fetched time and the attaching user's id. One slice MUST be at most 256 KiB, all slices of a schema at most 1 MiB and at most 20; beyond that `shapes_too_large`. Attaching to a schema whose mode is `off` MUST set the mode to `enforce`. A document in which no shape targets the schema's class MUST be refused with `shapes_no_target` naming the class IRI and the targets found. A document that cannot be parsed MUST be refused with `shapes_parse_failed` carrying line and column.

#### Scenario: Attach the GGM shapes by URL
- GIVEN a schema imported from GGM v3.0.0 class `Nummeraanduiding` with `configuration['x-rdf-class']` set
- WHEN an editor attaches `https://raw.githubusercontent.com/Gemeente-Delft/Gemeentelijk-Gegevensmodel/v3.0.0/v3.0.0/linked%20data/Gemeentelijk%20Gegevensmodel%20Linked%20Data-shapes.ttl`
- THEN `configuration.shacl.shapes` holds one slice whose `targetIris` contains the class IRI, whose `shapeCount` is under 50, whose body is under 64 KiB, and whose `source` carries `kind: provider`, the URL, `version: v3.0.0`, the sha256 and `license.spdx: EUPL-1.2`
- AND the schema's mode is `enforce` and the Shapes tab lists the slice with title `Nummeraanduiding`
- @e2e tests/e2e/ci/shacl-shapes-tab.spec.ts

#### Scenario: A file that targets another class is refused
- GIVEN a schema whose class IRI is `https://example.org/Person`
- WHEN a Turtle document is uploaded whose only shape has `sh:targetClass <https://example.org/Organisation>`
- THEN the response is 422 `shapes_no_target` with `detail.classIri` `https://example.org/Person` and `detail.targetsFound` `["https://example.org/Organisation"]`
- AND the schema's configuration is unchanged
- @e2e exclude {API refusal with no screen of its own; asserted by phpunit:Service\Shacl\ShapeAttachmentTest::testAFileTargetingAnotherClassIsRefused}

#### Scenario: A parse error names the position
- GIVEN any schema
- WHEN a Turtle document with a missing `.` on line 42 is uploaded
- THEN the response is 422 `shapes_parse_failed` with `detail.line` 42 and a `detail.message` from the parser
- @e2e exclude {API refusal; asserted by phpunit:Service\Shacl\ShapesParserTest::testAParseErrorNamesThePosition}

### Requirement: A schema has a SHACL mode (REQ-SHV-002)

A schema's `configuration.shacl.mode` MUST be one of `off`, `warn` and `enforce`: `off` for a schema without shapes, `enforce` from the moment shapes are attached unless the person attaching chooses `warn`. The whole block, slices included, MUST survive a schema save (it is on the pass-through list) and MUST be validated on save: an unknown key or value is refused with `shacl_config_invalid` naming the key, a slice whose body does not parse in its declared format is refused with `shapes_parse_failed`, and the size caps of REQ-SHV-001 apply. `mode` MUST be independent of `hardValidation`: SHACL runs whenever `mode` is not `off`.

#### Scenario: The block survives a save
- GIVEN a schema with `configuration.shacl = {"mode": "warn", "neighbourDepth": 1, "shapes": [<one valid slice>]}`
- WHEN the schema is saved through `PUT /api/schemas/{id}`
- THEN reading the schema back returns the same `shacl` block, slice body included
- @e2e exclude {persistence rule with no screen; asserted by phpunit:Db\Schema\ConfigurationEntryRulesTest::testTheShaclBlockPassesThrough}

#### Scenario: An unknown key is refused, not dropped
- GIVEN a schema
- WHEN `configuration.shacl = {"mode": "warn", "strict": true}` is saved
- THEN the response is 422 `shacl_config_invalid` with `detail.key` `strict`
- @e2e exclude {persistence rule with no screen; asserted by phpunit:Db\Schema\ConfigurationEntryRulesTest::testAnUnknownShaclKeyIsRefused}

#### Scenario: SHACL runs with hard validation off
- GIVEN a schema with `hardValidation = false` and `shacl.mode = enforce` and an attached shape with `sh:minCount 1` on `postcode`
- WHEN an object without `postcode` is created
- THEN the response is 422 `shacl_violation`
- @e2e exclude {write-path rule; asserted by phpunit:Service\ObjectServiceShaclTest::testShaclRunsWithHardValidationOff}

### Requirement: JSON Schema validation runs first and alone on failure (REQ-SHV-003)

On a write, JSON Schema validation MUST run before SHACL. When JSON Schema refuses the object, SHACL MUST NOT run and the 422 MUST be the existing one. When JSON Schema accepts, SHACL MUST run when `mode` is not `off`.

#### Scenario: A JSON Schema failure returns the existing body
- GIVEN a schema in `enforce` with an attached shape, and a property `age` of type `integer`
- WHEN an object with `age: "twelve"` is created
- THEN the response is 422 with a `type` keyword entry on `age` and no `report` member
- @e2e exclude {write-path order; asserted by phpunit:Service\ObjectServiceShaclTest::testJsonSchemaFailureSkipsShacl}

### Requirement: In enforce mode a violation refuses the write (REQ-SHV-004)

In `enforce`, a report with at least one result of severity `sh:Violation` MUST refuse the create or update with 422 `shacl_violation`, whose body carries `message`, `error`, `errors[]` in the existing entry shape with the added `severity` key, and `report` as a JSON-LD `sh:ValidationReport`. Results of severity `sh:Warning` or `sh:Info` MUST NOT refuse the write. A draft write MUST be treated as `warn` even in `enforce`.

#### Scenario: A GGM postcode violation refuses the write
- GIVEN the GGM `Nummeraanduiding` schema in `enforce` with the attached GGM slice whose `postcode` property shape carries `sh:pattern "^[1-9][0-9]{3} ?[A-Z]{2}$"`
- WHEN an object with `postcode: "1234A"` is created
- THEN the response is 422 with `error` `shacl_violation`, one entry with `property` `postcode`, `keyword` `sh:pattern`, `severity` `violation`, and `report."sh:conforms"` false
- AND no object is stored
- @e2e tests/e2e/ci/shacl-enforce-write.spec.ts

#### Scenario: A warning does not refuse
- GIVEN a schema in `enforce` with a shape of `sh:severity sh:Warning` on `telefoon` with `sh:minCount 1`
- WHEN an object without `telefoon` is created
- THEN the response is 201
- AND the stored object's validation metadata carries `shacl.warnings` 1
- @e2e exclude {write-path severity rule; asserted by phpunit:Service\ObjectServiceShaclTest::testAWarningDoesNotRefuse}

#### Scenario: A draft is saved with violations
- GIVEN a schema in `enforce` with a draft policy and a shape with `sh:minCount 1` on `postcode`
- WHEN a draft without `postcode` is saved
- THEN the response is 201 and the validation metadata carries `shacl.violations` 1
- @e2e exclude {draft policy interaction; asserted by phpunit:Service\ObjectServiceShaclTest::testADraftIsSavedWithViolations}

### Requirement: In warn mode the report is recorded (REQ-SHV-005)

In `warn`, the write MUST go through and the report summary and result list MUST be written into the object's validation metadata (`ObjectEntity::$validation`). Only the last report is kept. The object's quality score MUST reflect the report through the `shacl` rule of REQ-SHV-019 in the same save.

#### Scenario: A warn-mode object shows on the Data quality page
- GIVEN a schema in `warn` with a shape with `sh:maxLength 6` on `postcode` and the `shacl` quality rule
- WHEN an object with `postcode: "1234 ABC"` is created
- THEN the response is 201
- AND the object's `validation.shacl.conforms` is false, its `qualityStatus` is `poor`, and it appears in "Lowest-quality objects" on the Data quality page of that schema
- @e2e tests/e2e/ci/shacl-warn-data-quality.spec.ts

### Requirement: Every run yields a W3C validation report (REQ-SHV-006)

Every validation MUST produce an `sh:ValidationReport` with `sh:conforms` and one `sh:ValidationResult` per failure carrying `sh:focusNode`, `sh:resultPath` when the shape is a property shape, `sh:value` when there is one, `sh:sourceShape`, `sh:sourceConstraintComponent`, `sh:resultSeverity` and `sh:resultMessage`. The report MUST be serialisable as JSON-LD and as Turtle. The focus node IRI MUST be the object's `@id` per `json-ld-output`; nested nodes MUST use `<objectIRI>#/<json-pointer>`.

#### Scenario: The report in Turtle
- GIVEN an object whose on-demand validation fails one `sh:minCount`
- WHEN `POST /api/objects/{register}/{schema}/{id}/shacl` is called with `Accept: text/turtle`
- THEN the body parses as Turtle with one `sh:ValidationResult` whose `sh:sourceConstraintComponent` is `sh:MinCountConstraintComponent` and whose `sh:focusNode` is the object's `@id`
- @e2e exclude {machine-readable representation; asserted by phpunit:Service\Shacl\ShaclReportTest::testTurtleSerialisation}

#### Scenario: A nested node is addressed by pointer
- GIVEN an object with a nested `adres` object whose `postcode` fails a shape reached through `sh:node`
- WHEN the report is produced
- THEN the result's `sh:focusNode` is `<objectIRI>#/adres` and the error entry's `property` is `adres/postcode`
- @e2e exclude {report addressing rule; asserted by phpunit:Service\Shacl\DataGraphBuilderTest::testNestedNodesAreSkolemised}

### Requirement: The report maps onto the existing error model (REQ-SHV-007)

Each result MUST map to one entry `{property, keyword, message, severity, errors}` where `property` is the schema property of the result path (null for a node result), `keyword` is `sh:` plus the constraint parameter name, `message` is `sh:resultMessage` in the request language (else `nl`, else `en`, else generated) with `{$value}`, `{$path}` and `{$focusNode}` substituted as plain text, and `severity` is `violation`, `warning` or `info`.

#### Scenario: A Dutch message with a placeholder
- GIVEN a shape with `sh:message "Postcode {$value} heeft niet de vorm 1234 AB."@nl` and a request language `nl`
- WHEN the value `<b>x</b>` fails the pattern
- THEN the entry's `message` is `Postcode <b>x</b> heeft niet de vorm 1234 AB.` as text, and `keyword` is `sh:pattern`
- @e2e exclude {message rule; asserted by phpunit:Service\Shacl\ShaclReportTest::testMessageLanguageAndPlaceholders}

### Requirement: Value type constraints are evaluated (REQ-SHV-008)

The validator MUST evaluate `sh:class` (against `rdf:type` in the data graph, including the types of related objects), `sh:datatype` (datatype IRI and lexical validity) and all six `sh:nodeKind` values.

#### Scenario: sh:class on a relation
- GIVEN a `Nummeraanduiding` shape with a property shape `sh:path ggm:ligtAan ; sh:class ggm:OpenbareRuimte` and an object whose `ligtAan` relation points to an object of schema `Woonplaats`
- WHEN the object is validated
- THEN one result with `sh:sourceConstraintComponent sh:ClassConstraintComponent` and `sh:value` the related object's IRI
- @e2e exclude {constraint component; asserted by phpunit:Service\Shacl\Constraint\ClassConstraintTest and the W3C manifests core/property/class-*}

#### Scenario: An ill-formed date fails sh:datatype
- GIVEN a property shape `sh:datatype xsd:date` and an object value `2026-13-40` on a string property without `format`
- WHEN the object is validated
- THEN one `sh:DatatypeConstraintComponent` result
- @e2e exclude {constraint component; asserted by phpunit:Service\Shacl\Constraint\DatatypeConstraintTest and W3C core/property/datatype-ill-formed}

### Requirement: Cardinality, range and string constraints are evaluated (REQ-SHV-009)

The validator MUST evaluate `sh:minCount`, `sh:maxCount`, `sh:minExclusive`, `sh:minInclusive`, `sh:maxExclusive`, `sh:maxInclusive` (numeric, date, dateTime, time and string per XSD; an incomparable value fails), `sh:minLength`, `sh:maxLength`, `sh:pattern` with `sh:flags` (XPath regex translated to PCRE at attach time; untranslatable patterns refused with `shapes_unsupported_pattern`), `sh:languageIn` and `sh:uniqueLang`.

#### Scenario: W3C manifests for cardinality, range and string components pass
- GIVEN the W3C data-shapes Core manifests `core/property/minCount-*`, `maxCount-*`, `minExclusive-*`, `minInclusive-*`, `maxExclusive-*`, `maxInclusive-*`, `minLength-*`, `maxLength-*`, `pattern-*`, `languageIn-*`, `uniqueLang-*`
- WHEN the conformance harness runs them
- THEN every manifest's expected report matches, and the harness lists any skipped manifest with a reason
- @e2e exclude {conformance harness; asserted by phpunit:Service\Shacl\W3cConformanceTest::testCardinalityRangeAndStringManifests}

#### Scenario: An untranslatable pattern is refused at attach time
- GIVEN a shapes document with `sh:pattern "[a-z-[aeiou]]+"` (character class subtraction)
- WHEN it is attached
- THEN the response is 422 `shapes_unsupported_pattern` naming the shape and the pattern
- @e2e exclude {attach-time refusal; asserted by phpunit:Service\Shacl\PatternTranslatorTest::testSubtractionIsRefused}

### Requirement: Property pair, logical and shape-based constraints are evaluated (REQ-SHV-010)

The validator MUST evaluate `sh:equals`, `sh:disjoint`, `sh:lessThan`, `sh:lessThanOrEquals`, `sh:not`, `sh:and`, `sh:or`, `sh:xone`, `sh:node`, `sh:property`, `sh:qualifiedValueShape` with `sh:qualifiedMinCount`, `sh:qualifiedMaxCount` and `sh:qualifiedValueShapesDisjoint`, `sh:closed` with `sh:ignoredProperties`, `sh:hasValue` and `sh:in`, with a logical nesting cap of 32.

#### Scenario: W3C manifests for the remaining Core components pass
- GIVEN the W3C data-shapes Core manifests `core/node/*`, `core/property/equals-*`, `disjoint-*`, `lessThan-*`, `lessThanOrEquals-*`, `not-*`, `and-*`, `or-*`, `xone-*`, `node-*`, `property-*`, `qualified*`, `closed-*`, `hasValue-*`, `in-*`
- WHEN the conformance harness runs them
- THEN every manifest's expected report matches, and the harness lists any skipped manifest with a reason
- @e2e exclude {conformance harness; asserted by phpunit:Service\Shacl\W3cConformanceTest::testPairLogicalAndShapeManifests}

#### Scenario: sh:lessThan between two dates
- GIVEN a shape `sh:path ggm:begindatum ; sh:lessThan ggm:einddatum` and an object with `begindatum 2026-02-01` and `einddatum 2026-01-01`
- WHEN the object is validated
- THEN one `sh:LessThanConstraintComponent` result with `sh:value "2026-02-01"^^xsd:date`
- @e2e exclude {constraint component; asserted by phpunit:Service\Shacl\Constraint\LessThanConstraintTest::testDates}

### Requirement: Targets, severity, deactivation and paths are honoured (REQ-SHV-011)

The validator MUST resolve `sh:targetClass` (with `rdfs:subClassOf` chains inside the shapes graph), `sh:targetNode`, `sh:targetSubjectsOf`, `sh:targetObjectsOf` and the implicit class target. `sh:severity` MUST default to `sh:Violation`. A shape with `sh:deactivated true` MUST NOT be evaluated. Property paths MUST support predicate, inverse, sequence, alternative, zero-or-more, one-or-more and zero-or-one paths.

#### Scenario: W3C target and path manifests pass
- GIVEN the W3C manifests `core/targets/*`, `core/path/*`, `core/misc/severity-*`, `core/misc/deactivated-*`
- WHEN the conformance harness runs them
- THEN every manifest's expected report matches
- @e2e exclude {conformance harness; asserted by phpunit:Service\Shacl\W3cConformanceTest::testTargetsPathsAndMisc}

#### Scenario: A deactivated shape is listed but not evaluated
- GIVEN an attached slice with one shape `sh:deactivated true` whose constraint the object fails
- WHEN the object is validated
- THEN `sh:conforms` is true and the Shapes tab shows the shape with the label "deactivated"
- @e2e exclude {evaluation rule; asserted by phpunit:Service\Shacl\TargetResolverTest::testDeactivatedShapesAreSkipped}

### Requirement: Validation is available on demand (REQ-SHV-012)

`POST /api/objects/{register}/{schema}/{id}/shacl` MUST validate the stored object for a caller who may read it (404 otherwise) and return the report with property-level RBAC applied: `sh:value` of a property the caller may not read is `"withheld"`. `POST /api/objects/{register}/{schema}/shacl` MUST validate a body for a caller with the create right on that schema and register, write nothing, and return the report. Both MUST run regardless of `mode`, so a schema in `off` can be probed.

#### Scenario: A withheld value
- GIVEN a schema with property `bsn` readable by group `balie` only, an attached shape with `sh:pattern` on `bsn`, and a caller outside `balie` who may read the object
- WHEN the caller validates the stored object on demand
- THEN the result for `bsn` has `sh:value "withheld"` and a message without the value
- @e2e exclude {RBAC on the report; asserted by phpunit:Controller\ObjectsControllerShaclTest::testAWithheldValue}

#### Scenario: Probe a body without saving
- GIVEN a schema in `off` with an attached shape
- WHEN a caller with the create right posts a body to `/api/objects/{register}/{schema}/shacl`
- THEN the report is returned and no object exists afterwards
- @e2e tests/e2e/ci/shacl-object-sidebar.spec.ts (the sidebar's Check now button posts to the on-demand route and shows the result)

### Requirement: A schema can be validated in bulk (REQ-SHV-013)

The schema-wide SHACL run MUST be a quality audit (REQ-RCN-003, REQ-RCN-004) named "SHACL shapes of <schema>", population the schema, rules `[{"type": "shacl"}]`, tolerance 1.0, created on the first attach and reused. `POST /api/schemas/{id}/shacl/validate-all` (administrators) MUST run it, evaluating every object with the same adapter in chunks, writing each object's report into its validation metadata, recomputing its quality score, and keeping the run with its failures; `GET /api/schemas/{id}/shacl/report` MUST return the last run with a summary (objects checked, conforming, with violations, with warnings, counts per shape and per constraint component) and the link to its failures. `occ openregister:shacl:validate --schema <id> [--register <id>] [--limit N --offset M] [--format json|table]` MUST run the same over the console and exit non-zero when any violation exists.

#### Scenario: The GGM register in bulk
- GIVEN 1,210 `Nummeraanduiding` objects and the attached GGM slice in `warn`
- WHEN an administrator runs validate-all
- THEN the run reports progress, finishes with a summary `checked 1210`, its failures list names every object with a violation and the `sh:` rules it failed, exportable as CSV, and the Data quality page shows those objects as Poor
- @e2e tests/e2e/ci/shacl-bulk-run.spec.ts

#### Scenario: The occ command exits non-zero on violations
- GIVEN the same schema with at least one violating object
- WHEN `occ openregister:shacl:validate --schema <id> --format json` runs
- THEN the output is the summary as JSON and the exit code is 1
- @e2e exclude {occ operator command with no screen; asserted by phpunit:Command\ShaclValidateCommandTest::testExitCodeOnViolations}

### Requirement: SHACL-SPARQL constraints run through the in-process engine when it exists (REQ-SHV-014)

Depends on `sparql-endpoint` spec `sparql-engine-embedding` (REQ-SEE-001 to 005): `SparqlQueryServiceInterface::select()` with `SparqlBindings`, `SparqlDataset::withCandidate(array $object, Schema, Register, string $thingIri)` for the unsaved object, `SparqlDataset::reachableFrom()`, `SparqlPrincipal::system()`, `SparqlPath::fromShacl()`, `SparqlPrefixes::fromShacl()`, `SparqlLimitException`. When the engine is resolvable, `sh:sparql` constraints MUST run with `$this` (and `$value` on property shapes) bound, `$PATH` rendered by `SparqlPath::fromShacl()`, over `reachableFrom($objectIri, 2)->withCandidate(...)` as `SparqlPrincipal::system()`, each solution one result. When the engine is absent, each `sh:sparql` constraint MUST produce one result of severity `sh:Info` with the message "SPARQL constraint not evaluated: no SPARQL engine installed" when `shacl.sparqlConstraints` is `report`, or of severity `sh:Violation` when it is `fail`. A `SparqlLimitException` MUST produce a `sh:Violation` with message "constraint query exceeded limits".

#### Scenario: Without the engine the constraint is reported, not skipped
- GIVEN an attached slice with one `sh:sparql` constraint and no SPARQL engine installed, `sparqlConstraints: report`
- WHEN an object is validated
- THEN the report has one `sh:Info` result naming the constraint, and `sh:conforms` is true
- @e2e exclude {engine absence path; asserted by phpunit:Service\Shacl\Constraint\SparqlConstraintTest::testAbsentEngineReports}

#### Scenario: With the engine a SPARQL rule refuses
- GIVEN the sparql-endpoint engine installed and a shape with `sh:sparql [ sh:select "SELECT $this WHERE { $this ggm:einddatum ?e . $this ggm:begindatum ?b . FILTER(?e < ?b) }" ]`
- WHEN an object with `einddatum` before `begindatum` is created in `enforce`
- THEN the response is 422 `shacl_violation` with one entry whose `keyword` is `sh:sparql`
- @e2e exclude {depends on sparql-endpoint's engine-embedding lane; asserted by phpunit:Service\Shacl\Constraint\SparqlConstraintTest::testEngineRefuses once that lane is merged}

### Requirement: Evaluation limits fail closed (REQ-SHV-015)

The validator MUST bound value nodes per path (2,000), logical depth (32), path visits (10,000), results per report (5,000, the rest counted) and wall clock (200 ms per object in the write path, 2 s on demand and in bulk). A tripped cap MUST refuse the write in `enforce` with `shacl_limits_exceeded` and MUST appear as a `sh:Violation` result in `warn` and on demand. The write path MUST stay within 40 ms at p95 for the reference shape set, measured and reported by the build lane.

#### Scenario: A pathological path trips the cap
- GIVEN a shape with `sh:path [ sh:zeroOrMorePath ggm:heeftOnderdeel ]` over a cyclic graph with `neighbourDepth 2`
- WHEN the object is validated in `enforce`
- THEN the response is 422 `shacl_limits_exceeded` and the write is refused
- @e2e exclude {limit rule; asserted by phpunit:Service\Shacl\ShapeEvaluatorTest::testPathVisitCapFailsClosed}

#### Scenario: Recursive property shapes trip a cap
- GIVEN a shapes graph where shape A has `sh:property` B and B has `sh:property` A, over cyclic data
- WHEN an object is validated
- THEN the evaluation stops with `shacl_limits_exceeded`, from the nesting cap (32 shapes on one chain) or the evaluation cap (10,000 shape evaluations in one validation)
- @e2e exclude {limit rule; asserted by phpunit:Service\Shacl\ShapeEvaluatorTest::testRecursiveShapesStopAtTheDepthCap and ::testTheEvaluationCapSpansOneValidation}

#### Scenario: An overlong, cyclic or open path list is refused
- GIVEN an `sh:path` list with more members than the nesting cap, a cyclic list, or a list that does not end in `rdf:nil`
- WHEN the shapes are compiled
- THEN compiling fails, instead of compiling the members read so far
- @e2e exclude {compile rule; asserted by phpunit:Service\Shacl\PropertyPathTest::testAnOverlongCyclicOrOpenListIsRefused}

#### Scenario: A remote JSON-LD context is never fetched
- GIVEN a JSON-LD shapes slice whose `@context` is a URL
- WHEN the slice is parsed
- THEN no request leaves the server and the slice is refused, naming the context
- @e2e exclude {parse rule; asserted by phpunit:Service\Shacl\ShapeGraphTest::testARemoteJsonLdContextIsNeverFetched}

### Requirement: Related objects contribute their types, and more when asked (REQ-SHV-016)

With `neighbourDepth` 0 the data graph MUST contain the object's own triples and the `rdf:type` triples of every related object that exists. With `neighbourDepth` 1 or 2 the related objects' graphs MUST be included to that depth. Every neighbour read MUST go through `ObjectServiceInterface::runAsSystem()` with one `findAll` per target schema; the adapter MUST NOT query a mapper or a table itself. A relation to an object the engine does not return MUST contribute nothing. Neighbour-derived results MUST expose the neighbour's IRI only, never its values.

#### Scenario: sh:node across a relation needs depth 1
- GIVEN a shape with `sh:path ggm:ligtAan ; sh:node shape:OpenbareRuimte` and a related object that violates `shape:OpenbareRuimte`
- WHEN the object is validated with `neighbourDepth 0`
- THEN `sh:conforms` is true
- AND WHEN validated with `neighbourDepth 1`
- THEN one `sh:NodeConstraintComponent` result with `sh:value` the neighbour's IRI and no neighbour property values in the report
- @e2e exclude {data graph rule; asserted by phpunit:Service\Shacl\DataGraphBuilderTest::testNeighbourDepth}

#### Scenario: Neighbours are read through the engine only
- GIVEN a shape with `sh:class` on a relation and an object service double that records calls
- WHEN the object is validated
- THEN the only read is one `runAsSystem` call wrapping one `findAll` per related schema, and no mapper or database connection is touched by `lib/Service/Shacl/`
- @e2e exclude {architecture rule; asserted by phpunit:Service\Shacl\NeighbourReaderTest::testReadsThroughTheEngineOnly and a static check that lib/Service/Shacl imports no OCA\OpenRegister\Db mapper}

### Requirement: The validator is an adapter of the magic engine's write path (REQ-SHV-017)

A kernel port `ObjectWriteValidatorInterface` with one method `validate(ObjectWriteContext): WriteValidationOutcome` MUST exist, the engine's write path MUST call every registered validator after JSON Schema has accepted and merge their outcomes (refuse on any `refuse`, write the returned metadata into `ObjectEntity::$validation`), and the SHACL validator MUST be one registered implementation that holds no table, no SQL and no RBAC logic of its own.

#### Scenario: A second adapter rides the same port
- GIVEN a test adapter registered beside the SHACL adapter that refuses objects whose `name` is `forbidden`
- WHEN an object with `name: forbidden` that conforms to the shapes is created
- THEN the response is 422 with the test adapter's entry, and the SHACL adapter's metadata is still written
- @e2e exclude {port contract; asserted by phpunit:Service\Object\WriteValidatorPipelineTest::testOutcomesAreMerged}

### Requirement: Switching into enforce checks the stored objects and changes none (REQ-SHV-018)

Every transition into `enforce` (attaching shapes to a schema in `off`, a `PUT` of the mode, an import attaching shapes, the GGM preset) MUST run the schema's SHACL audit of REQ-SHV-013 after commit, MUST alter or delete no stored object, and MUST leave every violating object stored and readable with its report in `validation.shacl` and its quality status recomputed. In `enforce`, an update to a violating object MUST be refused with the full report unless the update leaves the object conforming or is a draft. Before an import attaches shapes to a schema that already holds objects, the wizard MUST start a dry run over **every** stored object as a queued job (`POST /api/schemas/{id}/shacl/dry-run`, administrators, no metadata and no score written), show its progress and result, and offer "Continue and accept invalid objects" (default, attaches in `enforce`), "Attach in warn" and "Do not attach", whatever the count.

#### Scenario: Attaching GGM shapes to a register with history
- GIVEN a `Nummeraanduiding` schema with 1,210 objects of which 6 violate the GGM shapes, in `off`
- WHEN an administrator attaches the GGM shapes and chooses "Continue and accept invalid objects"
- THEN the response is 200, the mode is `enforce`, all 1,210 objects are still stored, the SHACL audit runs and ends with `violations: 6`, and the Data quality page lists the 6 as Poor with the audit run's failures
- @e2e tests/e2e/ci/shacl-enforce-switch.spec.ts

#### Scenario: Fixing a violating object
- GIVEN one of those 6 objects, violating `sh:pattern` on `postcode`
- WHEN it is updated with the same wrong `postcode` and a changed `huisnummer`
- THEN the response is 422 `shacl_violation` naming `postcode`
- AND WHEN it is updated with a correct `postcode`
- THEN the response is 200, its `validation.shacl.conforms` is true and its `qualityStatus` is no longer `poor` for that rule
- @e2e exclude {write-path rule; asserted by phpunit:Service\ObjectServiceShaclTest::testAViolatingObjectMustBeFixedToBeUpdated}

#### Scenario: The wizard dry-runs the whole table and lets the person continue
- GIVEN the same schema and the import wizard about to attach the GGM shapes
- WHEN the preview step loads
- THEN a dry-run job over all 1,210 objects starts, the wizard shows its progress, then "1,204 of 1,210 objects conform. 6 would be invalid" with counts per constraint, and the choices "Continue and accept invalid objects" (default), "Attach in warn", "Do not attach"
- AND no object's `validation` block or quality score has changed
- @e2e tests/e2e/ci/shacl-ggm-import.spec.ts

#### Scenario: The dry run writes nothing
- GIVEN a schema with 50 objects and a candidate slice
- WHEN the dry-run job runs to completion
- THEN its result reports the counts and the violating ids, and every object's `validation`, `qualityScore` and `updated` are byte for byte what they were
- @e2e exclude {job side-effect rule; asserted by phpunit:BackgroundJob\ShaclDryRunJobTest::testWritesNothing}

### Requirement: SHACL is a data-quality rule type (REQ-SHV-019)

`x-openregister-quality.rules` MUST accept `{"type": "shacl", "weight": n}`, scored by the same scorer as the other rule types with the graded sub-score `1 - shapesViolated / shapesEvaluated`: `shapesEvaluated` is the number of shapes applied to the object (property shapes reached through the targeting node shape, plus one per node-level constraint), `shapesViolated` the number of those with at least one `sh:Violation` result; a shape with several violations counts once; warnings and infos MUST NOT count; `shapesEvaluated` 0 MUST score 1.0. The adapter MUST write both counts into `validation.shacl` and the scorer MUST read them without re-running SHACL. The sub-score MUST enter the weight-normalised mean like every other rule type and `qualityStatus` MUST follow the schema's existing thresholds. Attaching shapes to a schema whose annotation has no `shacl` rule MUST add one with weight 1 (creating the annotation when absent); removing the last slice MUST remove the rule the attach added; a rule the schema declared itself MUST be left as declared. `QualityAuditEvaluator::RULE_TYPES` MUST include `shacl`.

#### Scenario: The score follows the report, graded
- GIVEN a schema with rules `[{"type": "shacl"}]` and an attached node shape with 20 property shapes
- WHEN an object with one wrong `postcode` is saved in `warn`
- THEN `validation.shacl` carries `shapesEvaluated` 20 and `shapesViolated` 1 and its `qualityScore` is 0.95
- AND WHEN another object missing six required fields is saved
- THEN its `qualityScore` is 0.70 and it ranks below the first in "Lowest-quality objects"
- AND WHEN the first is saved again conforming
- THEN its `qualityScore` is 1.0
- @e2e exclude {scorer rule; asserted by phpunit:Service\Quality\QualityScorerShaclTest::testTheScoreFollowsTheReport}

#### Scenario: Attaching adds the rule once
- GIVEN a schema without `x-openregister-quality`
- WHEN shapes are attached, then a second slice is attached
- THEN the annotation has exactly one `shacl` rule with weight 1
- AND WHEN both slices are removed
- THEN the `shacl` rule is gone
- @e2e exclude {attach side effect; asserted by phpunit:Service\Shacl\ShapeAttachmentTest::testAttachingAddsTheQualityRuleOnce}
