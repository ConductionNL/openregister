# object-save-semantics Specification

## Purpose
What a bulk update writes and keeps, and how a save reports the undeclared properties it dropped.

## Requirements

### Requirement: A bulk update writes what a row carries and keeps what it omits

`saveObjects()` SHALL update an existing object with the properties its row carries, an explicit null clearing one, and SHALL keep every property the row omits. This MUST hold for every row whatever else is in the batch: rows are written in groups of the same set of columns. The bulk result SHALL carry `updateMode: "merge"`. The single `saveObject()` replaces (an omitted declared property becomes null) and `patchObject()` merges; the docblocks of all three state this.

#### Scenario: A row that omits a property keeps it

- **GIVEN** a stored object with `title` and `note`
- **WHEN** a bulk save updates it with a row carrying only `title`, in a batch where another row carries `note`
- **THEN** the object's `note` is unchanged
- @e2e exclude a bulk write with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicMapper\DroppedPropertiesReportedTest::testRowsAreGroupedByShapeInInputOrder (the row carrying only `title` is written in its own group, so it never takes NULL for the `note` another row carries; seen red with every row put in one group)

### Requirement: A save says which undeclared properties it dropped

A property the schema does not declare is still not stored. The single save SHALL list the dropped names in the response under `@self.droppedProperties`, absent when none were dropped. The bulk save SHALL log a warning once per schema and property and list the dropped names per object uuid in the result under `droppedProperties`, absent when none were dropped. Keys starting with `@` or `_`, and `id` and `uuid`, are not user data and are never listed. A schema that declares no properties lists none.

#### Scenario: Single save

- **WHEN** an object is saved with `bogus` on a schema that declares `title` only
- **THEN** the response's `@self.droppedProperties` is `["bogus"]` and `bogus` is not stored
- @e2e exclude the response of a save with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicMapper\DroppedPropertiesReportedTest::testSingleSaveListsDroppedPropertiesInSelf and ::testAnUndeclaredPropertyIsReportedAndNotStored (seen red with the undeclared key left on the object)

#### Scenario: Bulk save

- **WHEN** two objects are bulk saved with `bogus`
- **THEN** the result's `droppedProperties` lists `bogus` for both uuids and one warning is logged
- @e2e exclude the result of a bulk save with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjectsDroppedPropertiesResultTest::testTheResultListsTheDroppedPropertyForBothObjects (the list, and the key left out when nothing was dropped) and phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicMapper\DroppedPropertiesReportedTest::testBulkCollectorListsPerUuidAndWarnsOnce (one warning for the property)
