# object-validation Specification

## Purpose
OpenRegister checks an object against its schema before saving it. This spec sets how stored values that the schema allows to be empty, such as a null on an optional property, pass that check.

## Requirements

### Requirement: A stored null on an optional property validates as absent

When a non-required property holds null and its enum does not list null, validation SHALL treat the property as absent. This SHALL hold when the enum lists the empty string, which OpenRegister stores as null. A required property holding null SHALL still fail.

#### Scenario: a contract saved without a renewal outcome is edited

- GIVEN a schema with optional `renewalLeadOutcome` (string, enum "", won, lost)
- AND an object stored with `renewalLeadOutcome` null
- WHEN the object is validated for an update
- THEN validation succeeds
- @e2e exclude a validation rule with no screen of its own; asserted by phpunit:Service\Object\ValidateObjectStoredNullTest::testAnEmptyStringStoredAsNullValidatesAsAbsent (an optional `renewalLeadOutcome` of null, enum "", won, lost, validates)

#### Scenario: a required property is null

- GIVEN a required string property with an enum
- WHEN it holds null
- THEN validation fails
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\ValidateObjectStoredNullTest::testARequiredNullStillFails

### Requirement: A schema's inline composition subschemas are enforced

The schema object OpenRegister validates an object against SHALL carry the `allOf`, `oneOf` and `anyOf` subschemas the schema declares inline (an entry that is a JSON Schema such as `{"if": ..., "then": ...}` or `{"required": [...]}`), so a conditional-required, a discriminated union or an "at least one of" holds on save as declared. An entry that names another schema (a scalar id, uuid or slug, or `{"$ref": "..."}`) SHALL stay with schema composition and SHALL NOT be handed to the validator; a `oneOf` or `anyOf` list that names another schema SHALL be left out as a whole, because dropping its references would change which options count.

#### Scenario: A conditional-required in allOf
- **GIVEN** a schema whose `allOf` holds `{"if": {"properties": {"category": {"const": "vehicle"}}, "required": ["category"]}, "then": {"required": ["listPrice", "fuelType"]}}`
- **WHEN** an object with `category: "vehicle"` and no `fuelType` is saved
- **THEN** validation SHALL fail
- **AND** an object with another category SHALL pass without those fields
- @e2e exclude covered by tests/Unit/Db/SchemaInlineCompositionTest.php::testAConditionalRequiredInAllOfIsEnforced (phpunit)

#### Scenario: A discriminated union in oneOf
- **GIVEN** a schema whose `oneOf` holds two inline branches keyed on `category`
- **WHEN** an object matches neither branch's required fields
- **THEN** validation SHALL fail
- @e2e exclude covered by tests/Unit/Db/SchemaInlineCompositionTest.php::testADiscriminatedUnionInOneOfIsEnforced (phpunit)

#### Scenario: References stay with composition
- **GIVEN** a schema whose `allOf` holds `"person"`, `{"$ref": "#/components/schemas/Party"}` and one inline subschema
- **WHEN** its validation schema object is built
- **THEN** its `allOf` SHALL hold only the inline subschema
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\SchemaInlineCompositionTest::testReferencesToOtherSchemasAreLeftOut
