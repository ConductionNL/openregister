## MODIFIED Requirements

### Requirement: Cross-Object Reference Lookups
Computed expressions MUST support referencing properties of related objects via the `_ref` namespace. When a schema property holds a UUID reference to another object, ComputedFieldHandler MUST resolve that reference and make the referenced object's data available under `_ref.propertyName` in the Twig context. Resolution is one level deep: a referenced object's own references are not followed, so a nested value is readable only when the referenced object stores it itself.

#### Scenario: Lookup a property from a referenced object
- **GIVEN** schema `orders` with property `klant` (UUID reference to schema `klanten`)
- **AND** a computed property `klant_naam` with expression `{{ _ref.klant.naam }}`
- **WHEN** the order references a klant object with `naam: "Gemeente Utrecht"`
- **THEN** ComputedFieldHandler MUST resolve the klant UUID via MagicMapper.find()
- **AND** `klant_naam` MUST be computed as `Gemeente Utrecht`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testLookupAPropertyFromAReferencedObject

#### Scenario: Null reference returns empty data
- **GIVEN** a computed field referencing `{{ _ref.klant.naam }}`
- **WHEN** the `klant` property is null (no reference set)
- **THEN** `_ref.klant` MUST resolve to an empty array
- **AND** the expression MUST evaluate to an empty string (not throw an error)
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testNullReferenceReturnsEmptyData

#### Scenario: Nested cross-reference within depth limit
- **GIVEN** an order references a customer, and the customer stores `organisation_name` itself
- **AND** a computed field uses `{{ _ref.customer.organisation_name }}`
- **WHEN** the order is saved
- **THEN** the customer is looked up once and the stored `organisation_name` is the computed value
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testANestedValueIsReadFromTheReferencedObjectItself

#### Scenario: Cross-reference exceeding MAX_REF_DEPTH
- **GIVEN** an order references a customer, and the customer holds a reference to an organisation
- **AND** a computed field uses `{{ _ref.customer.organisation.name }}`
- **WHEN** ComputedFieldHandler resolves the references
- **THEN** only the customer is looked up (one level); the organisation is not followed
- **AND** the expression renders an empty value instead of throwing an error
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testAReferenceOfAReferencedObjectIsNotFollowed

#### Scenario: Referenced object does not exist
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a computed field references `{{ _ref.klant.naam }}`
- **AND** the klant UUID points to a deleted or non-existent object
- **WHEN** MagicMapper.find() throws DoesNotExistException
- **THEN** `_ref.klant` MUST resolve to an empty array
- **AND** the error MUST be logged at debug level

### Requirement: Aggregation Functions Across Related Objects
Computed expressions MUST support aggregation over collections of related objects. When a property references an array of UUIDs (one-to-many relation), the system MUST resolve all referenced objects and provide aggregation functions (SUM, COUNT, AVG, MIN, MAX) as Twig functions or filters.

#### Scenario: COUNT of related objects
- **GIVEN** schema `projecten` with property `taken` (array of UUID references to schema `taken`)
- **AND** a computed field `aantal_taken` with expression `{{ taken|length }}`
- **WHEN** `taken` contains 5 UUIDs
- **THEN** `aantal_taken` MUST be computed as `5`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testCountOfRelatedObjects

#### Scenario: SUM of a property across related objects
- **GIVEN** schema `projects` with property `tasks` (array of references to schema `tasks`)
- **AND** a computed field `total_hours` with expression `{{ _ref_list.tasks|map(t => t.hours)|reduce((carry, v) => carry + v, 0) }}`
- **WHEN** the referenced tasks have hours values `[8, 4, 6, 2]`
- **THEN** `total_hours` MUST be computed as `20`
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldReferenceScenarioTest.php::testSumAndAverageAcrossRelatedObjects (phpunit)

#### Scenario: AVG of a property across related objects
- **GIVEN** a computed field `average_score` with expression `{{ _ref_list.reviews|map(r => r.score)|reduce((c, v) => c + v, 0) / (_ref_list.reviews|length) }}`
- **WHEN** scores are `[8, 7, 9]`
- **THEN** `average_score` MUST be computed as `8`
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldReferenceScenarioTest.php::testSumAndAverageAcrossRelatedObjects (phpunit)

#### Scenario: Empty collection returns zero for aggregation
- **GIVEN** a computed field aggregating over `_ref_list.tasks`, the AVG expression guarded with `(_ref_list.tasks|length) > 0 ? ... : 0`
- **WHEN** the `tasks` array is empty
- **THEN** `_ref_list.tasks` MUST be an empty list
- **AND** COUNT MUST return `0`
- **AND** SUM MUST return `0`
- **AND** the guarded AVG MUST return `0` (an unguarded division by zero is a failed evaluation and leaves the field null)
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldReferenceScenarioTest.php::testEmptyCollectionReturnsZeroForAggregation (phpunit)

### Requirement: Audit Trail for Computed Values
Changes to computed field values MUST be tracked in the audit trail just like manually-entered values. The audit trail MUST record the previous and new computed values, and MUST indicate, by naming the field under `computedFields`, that the change was system-generated (by the computed field engine) rather than user-initiated.

#### Scenario: Computed value change recorded in audit trail
- **GIVEN** an object with computed `fullName: "Jan de Vries"`
- **WHEN** `surname` is updated to `van Dijk`, causing `fullName` to recompute to `"Jan van Dijk"`
- **THEN** the audit trail entry MUST include the change from `"Jan de Vries"` to `"Jan van Dijk"` for `fullName`
- **AND** the entry MUST name `fullName` under `computedFields`, which marks that change as made by the computed field engine and not typed by a user
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:Db\AuditTrail\ComputedChangeMarkerTest::testARecomputedFieldIsNamedAndAUserFieldIsNot

#### Scenario: Batch recalculation audit trail
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a formula change triggers batch recalculation of 100 objects
- **WHEN** the background job processes each object
- **THEN** each object MUST receive an audit trail entry for the computed field change
- **AND** the audit trail MUST reference the schema change that triggered the recalculation

#### Scenario: Read-time computed fields are NOT audited
- **GIVEN** a computed field with `evaluateOn: read`
- **WHEN** the computed value changes because source data changed
- **THEN** no audit trail entry MUST be created for the read-time computed field (since it is never persisted)
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testReadTimeComputedFieldsAreNotAudited
