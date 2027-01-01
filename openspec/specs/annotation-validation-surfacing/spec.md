# annotation-validation-surfacing Specification

## Purpose

Makes a discarded `x-openregister-*` advisory-annotation declaration visible in the schema-save API
response, so a schema author cannot mistake "the save succeeded" for "the annotated feature works" —
closing a discard path that previously surfaced only as a `nextcloud.log` warning line.

## Requirements

### Requirement: A schema-save response MUST surface every discarded advisory-annotation validation error
When a schema-save annotation validator (`lifecycle`, `aggregations`, `calculations`, `quality`,
`dedup`, `survivorship`, `merge`) returns errors, the response MUST carry one `warnings` entry per
discarded annotation, naming the family, the schema slug and the error messages. Whether the save
succeeds MUST NOT change: a failing advisory annotation still does not abort it.

#### Scenario: A discarded aggregations annotation appears in the save response warnings
- **GIVEN** a schema is saved with an `x-openregister-aggregations` block that fails validation
- **WHEN** the save completes
- **THEN** the response MUST include a `warnings` entry with `family: "aggregations"`, the schema
  slug, and the validator's error message(s)
- **AND** the schema MUST still be saved (the save MUST NOT fail)
- @e2e exclude a save response field with no screen of its own; asserted by phpunit:Controller\SchemasControllerTest::testCreateListsTheDiscardedAnnotations (a create answers 201 with the schema and a `warnings` entry of family `aggregations`, the schema slug and the validator's message) and Db\SchemaMapperDiscardedAnnotationsTest::testEachDiscardedFamilyIsListedAndStillLogged (the mapper lists each invalid family with the schema slug and its messages, and the save stands)

#### Scenario: A schema with no annotation problems has an empty warnings list
- **GIVEN** a schema is saved with valid (or absent) `x-openregister-*` annotations
- **WHEN** the save completes
- **THEN** the response's `warnings` list MUST be empty
- @e2e exclude covered by tests/Unit/Controller/SchemasControllerTest.php::testAnUpdateWithoutFlowWarningsReturnsTheSchemaAsBefore (phpunit)

#### Scenario: Multiple discarded annotation families are each reported
- **GIVEN** a schema's save has both an invalid `x-openregister-calculations` block and an invalid
  `x-openregister-quality` block
- **WHEN** the save completes
- **THEN** the response MUST include two separate `warnings` entries, one per family, each with its
  own error messages
- @e2e exclude {a save-time check with no screen of its own; asserted by phpunit:Db\SchemaMapperDiscardedAnnotationsTest::testEachDiscardedFamilyIsListedAndStillLogged (two invalid families on one save give two entries, each with messages)}

#### Scenario: A discarded annotation is still logged, unchanged
- **GIVEN** a schema save triggers a discarded annotation
- **WHEN** the save completes
- **THEN** a `nextcloud.log` warning MUST still be recorded naming the schema and annotation family,
  in addition to (not instead of) the response `warnings` entry
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\SchemaMapperDiscardedAnnotationsTest::testEachDiscardedFamilyIsListedAndStillLogged

### Requirement: A dropped configuration key is named in the warnings of a save and an import
When a schema save drops a configuration key (an undeclared `x-openregister-*` key) or drops or only
partly keeps the value of a known key (for example `linkedTypes` naming an integration that is not
registered), the save MUST add one `warnings` entry with `family: "configuration"`, the schema slug
and a message naming the key. A configuration import MUST carry those entries in its own `warnings`,
so it no longer answers `Import successful` with no warning while a key it sent was dropped
(openregister#3985). The log line stays, and the save still succeeds.

#### Scenario: an import with a partly unknown linkedTypes list
- **GIVEN** a configuration whose schema declares `linkedTypes: ["mail", "talk", "deck", "nosuchintegration"]` and `tmloDefaults`
- **WHEN** it is imported through `POST /api/configurations/import`
- **THEN** the schema stores `linkedTypes: ["mail", "talk", "deck"]` and the whole `tmloDefaults` block
- **AND** the import's `warnings` hold one `configuration` entry for the schema naming `linkedTypes`
- @e2e exclude {covered by `SchemaMapperDroppedConfigurationWarningsTest`; checked live on PostgreSQL 16}
