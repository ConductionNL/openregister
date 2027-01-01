## ADDED Requirements

### Requirement: An objects section can count across the whole instance

A report section of source `objects` MAY declare `scope: instance`, on the section or on the template's `dataSource`, instead of a register and a schema. The engine SHALL then run the section's count on every register and schema of the instance with the reader's rights, leave out every pair the reader may not read, and add up the counts, per group key for a grouped section. Filters and the period SHALL apply to every pair exactly as they do on a register-and-schema section. An instance-wide section SHALL only count; any other metric, a series, a status history, `currentValue` and the per-object metrics SHALL be refused. A section of source `objects` with neither a register and a schema nor `scope: instance` SHALL be refused with the existing message.

#### Scenario: An instance-wide section counts every object the reader may read

- **GIVEN** objects in two registers and three schemas, some of which the reader may not read
- **WHEN** a template section of source `objects` declares `scope: instance` instead of a register and a schema
- **THEN** its count is the number of objects across all of them that the reader may read
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Reporting\ReportInstanceObjectsTest::testAnInstanceWideTotalCountsEveryObjectTheReaderMayRead

#### Scenario: Filters and periods work as on a scoped section

- **GIVEN** an instance-wide section with a filter on a metadata field (`owner` empty, `organisation` empty, `expires` before the period end, deleted)
- **WHEN** the template renders
- **THEN** the count honours the filter and the period exactly as a register-and-schema section does
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Reporting\ReportInstanceObjectsTest::testFiltersAndThePeriodReachEveryPairAsOnAScopedSection

#### Scenario: A grouped instance-wide section adds up each group

- **GIVEN** an instance-wide section grouped by a field
- **WHEN** two schemas each answer a count for the same group key
- **THEN** the section carries that key once, with the two counts added up
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Reporting\ReportInstanceObjectsTest::testAGroupedSectionAddsUpEachKeyAcrossThePairs

#### Scenario: A section without a scope is still refused

- **GIVEN** a section of source `objects` with neither a register and schema nor `scope: instance`
- **WHEN** the template is saved
- **THEN** it is refused with the existing message
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Reporting\ReportSectionSourceTest::testASectionWithoutAScopeIsStillRefused

#### Scenario: A pair that fails for another reason fails the render

- **GIVEN** an instance-wide `objects` section and a pair whose aggregation fails for a reason other than not-authorized or not-found, such as a database error
- **WHEN** the template renders
- **THEN** the failure is logged with the register and schema and the render fails, so a low total never passes for a correct one
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Reporting\ReportInstanceObjectsTest::testAFailureOtherThanNotFoundIsLoggedAndRethrownNotCountedAsZero

#### Scenario: A schema the runner reports as not found adds nothing

- **GIVEN** an instance-wide `objects` section and a schema the runner reports as not found
- **WHEN** the template renders
- **THEN** that pair adds nothing and the render does not fail
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Reporting\ReportInstanceObjectsTest::testASchemaNotFoundThroughTheResolverAddsNothingAndLogsNothing
