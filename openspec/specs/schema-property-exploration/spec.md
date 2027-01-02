---
status: done
---

# schema-property-exploration Specification

## Purpose

TBD - created by archiving change retrofit-2026-05-25-bw2-svc-flat-3. Update Purpose after archive.

## Requirements

### Requirement: SchemaService MUST discover undeclared properties by analysing a schema's stored objects

`SchemaService::exploreSchemaProperties(int $schemaId)` MUST inspect every `ObjectEntity` stored under the given schema and return a property-discovery report describing the JSON payload shape actually present in the data, independent of the schema's declared `properties`. The method MUST resolve the schema via `SchemaMapper::find()` and MUST throw an `\Exception` carrying the schema id when the schema does not exist. It MUST load the objects via `ObjectEntityMapper::findBySchema($schemaId)` and, when no objects exist, MUST return a report whose `total_objects` is `0`, whose `discovered_properties` and `suggestions` are empty, whose `existing_properties` echoes the schema's declared properties, and whose `message` states that no objects were available for analysis.

For each object the method MUST analyse the `getObject()` payload after removing the `@self` metadata key, MUST count per-property usage across all objects (including objects where the value is `null` or the empty string), and MUST derive, for each non-empty value, the detected scalar/array/object type, string length range, detected string format, and numeric range. Per-property usage MUST be expressed both as a raw count and as a percentage of total objects. The returned report MUST include `discovered_properties`, `existing_properties`, `property_usage_stats`, `data_types`, an `analysis_date` in ISO-8601 (`c`) format, and a `suggestions` array that merges suggestions for newly-discovered properties with improvement suggestions for already-declared properties, plus an `analysis_summary` carrying `new_properties_count`, `existing_properties_improvements`, and `total_recommendations`.

#### Scenario: Exploring a schema with no objects returns an empty report
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with id `7` that has zero stored objects
- **WHEN** `SchemaService::exploreSchemaProperties(7)` is called
- **THEN** the report's `total_objects` MUST be `0`
- **AND** `discovered_properties` and `suggestions` MUST be empty arrays
- **AND** `existing_properties` MUST equal the schema's declared properties
- **AND** a `message` field MUST indicate that no objects were available for analysis

#### Scenario: Discovered properties carry usage counts and percentages
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with 4 stored objects, 3 of which carry a `phoneNumber` string in their payload
- **WHEN** `SchemaService::exploreSchemaProperties()` runs
- **THEN** `property_usage_stats['counts']['phoneNumber']` MUST be `3`
- **AND** `property_usage_stats['percentages']['phoneNumber']` MUST be `75.0`
- **AND** the discovered `phoneNumber` entry MUST record a `usage_percentage` of `75.0`

#### Scenario: The `@self` metadata key is excluded from analysis

- **GIVEN** stored objects whose payloads include a `@self` key alongside business properties
- **WHEN** the payloads are analysed
- **THEN** the `@self` key MUST NOT appear in `discovered_properties` or `property_usage_stats`
- @e2e exclude {a PHP service call with no screen of its own; asserted by phpunit:Service\SchemaServiceTest::testExploreSchemaPropertiesLeavesTheSelfMetadataOut}

#### Scenario: A missing schema raises an exception
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema id that does not resolve via `SchemaMapper::find()`
- **WHEN** `SchemaService::exploreSchemaProperties()` is called
- **THEN** an `\Exception` MUST be thrown whose message references the requested schema id

### Requirement: SchemaService MUST apply confirmed exploration suggestions back onto a schema

`SchemaService::updateSchemaFromExploration(int $schemaId, array $propertyUpdates)` MUST merge the supplied property definitions onto the schema's existing `properties` map — each key in `$propertyUpdates` overwriting or adding the corresponding entry while leaving untouched properties intact — and MUST persist the result. After merging, the method MUST call `Schema::regenerateFacetsFromProperties()` so that facet configuration stays consistent with the new property set, then persist via `SchemaMapper::update()` and return the updated `Schema`. Any failure during lookup, merge, or persistence MUST be logged at `error` level and re-thrown as an `\Exception` whose message wraps the underlying error.

#### Scenario: New and changed properties are merged without dropping existing ones
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose `properties` already contains `name`
- **WHEN** `updateSchemaFromExploration($id, ['email' => ['type' => 'string'], 'name' => ['type' => 'string', 'format' => 'fullname']])` is called
- **THEN** the persisted schema MUST contain `name` (with the updated definition) AND `email`
- **AND** `Schema::regenerateFacetsFromProperties()` MUST be invoked before persistence
- **AND** the updated `Schema` entity MUST be returned

#### Scenario: A persistence failure is logged and re-thrown
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** `SchemaMapper::update()` throws during the save
- **WHEN** `updateSchemaFromExploration()` runs
- **THEN** an `error` log MUST be emitted referencing the schema id
- **AND** an `\Exception` whose message wraps the underlying error MUST be re-thrown

### Requirement: A property can carry its name in several languages

A schema property MAY carry a `titles` modifier mapping BCP 47 language tags to
a name. The schema validator SHALL refuse a key that is not a language tag and
a value that is not a non-empty string, naming the property. The property
vocabulary SHALL publish the modifier. Export and import SHALL keep it.

#### Scenario: an administrator names a field in Dutch and English

- **GIVEN** an administrator editing schema `klant` in the schema edit modal
- **WHEN** the administrator gives property `contractEnd` the names "Einddatum contract" for `nl` and "Contract end date" for `en` and saves
- **THEN** the stored property holds `titles: { "nl": "Einddatum contract", "en": "Contract end date" }` beside its `title`
- @e2e exclude the schema edit modal only submits the property JSON; asserted by phpunit:Service\Schemas\PropertyTitlesTest::testANameInEachLanguageIsAccepted (the schema save accepts `titles` in each language) and ::testAReadInALanguageAnswersTheTitlesAndKeepsTheMap (the map stays beside `title`); the modal itself is not proven here

#### Scenario: a bad language key is refused
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** the same administrator
- **WHEN** the schema is saved through `PUT /api/schemas/{id}` with `titles: { "dutch language": "Einddatum" }` on a property
- **THEN** the save is refused with 422 naming the property and the key

### Requirement: A schema read can answer names in the reader's language

A schema read with a `_lang` parameter or an `Accept-Language` header SHALL
answer each property's `title` from `titles` for that language, then for its
base language, and SHALL keep the stored `title` when neither exists. A read
without a language SHALL return the schema as stored.

#### Scenario: a colleague who works in English

- **GIVEN** the schema from the first scenario
- **WHEN** a colleague's app reads `GET /api/schemas/{id}?_lang=en`
- **THEN** property `contractEnd` has `title` "Contract end date"
- **AND** a read with `_lang=de` has the stored `title`
- @e2e tests/e2e/ci/field-names-per-language.spec.ts

### Requirement: A property declares what the portal may do with it

A schema property SHALL accept `portal` with one of `none`, `read` or `edit`,
and the property validator SHALL refuse any other value. For a read made on
behalf of a portal subject, OpenRegister SHALL leave out every property whose
`portal` is `none` or absent. For a write made on behalf of a portal subject,
OpenRegister SHALL refuse a change to a property whose `portal` is not `edit`,
naming the property, and SHALL write nothing. Callers without a portal subject
SHALL see no change.

#### Scenario: an internal note stays off the portal
@e2e exclude the portal reads on behalf of a resident through portaliq; OpenRegister has no resident screen of its own

- GIVEN a `case` schema whose `internalNote` has no `portal` key and whose `subject` has `portal: "read"`
- WHEN the portal reads the resident's case on behalf of that resident
- THEN the answer carries `subject` and no `internalNote`

#### Scenario: the resident changes only what they may change
@e2e exclude the portal writes on behalf of a resident through portaliq; OpenRegister has no resident screen of its own

- GIVEN a `case` schema whose `phone` has `portal: "edit"` and `subject` has `portal: "read"`
- WHEN the portal saves a change to `subject` on behalf of the resident
- THEN the write is refused naming `subject`, and the case is unchanged

#### Scenario: a wrong value is refused at save

- GIVEN a schema author setting `portal: "write"` on a property
- WHEN the schema is saved
- THEN the save is refused naming the property and the accepted values
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Schemas\PropertyValidatorHandlerTest::testAnUnknownPortalLevelIsRefusedNamingThePropertyAndTheValues
