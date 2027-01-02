## ADDED Requirements

### Requirement: A calculated column of a grouped section may carry a threshold level per row
A calculated column of a `grouped` section MAY declare `thresholds` in the form a metric section uses: a list of `{min?, level}`, read highest `min` first, with an entry without `min` as the level below every other. The section's table MUST then carry `levels`, one entry per row that names, by column key, the level the row's value reaches, and `thresholds`, the validated thresholds by column key. A null value MUST have no level. Thresholds with an entry without `level` or with a non-numeric `min` MUST be refused when the section is checked, before any data is read, with a message that names the column. The tabular writers MUST show a `<column> level` column after each levelled column. A section without levelled columns MUST render as before.

#### Scenario: A grouped column gets a level per row
- GIVEN a grouped section with a calculated column `utilization` that declares thresholds `[{min: 0.9, level: non-compliant}, {min: 0.75, level: at-risk}, {level: on-track}]`
- WHEN the template renders and one group's utilization is 0.8
- THEN that row's entry in `levels` names `at-risk` for `utilization`, and the table's `thresholds` lists the column's thresholds highest first
- @e2e exclude behaviour with no screen of its own, asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportGroupedColumnThresholdsTest::testEachRowCarriesTheLevelItsValueReaches and ::testTheTableNamesTheColumnsThresholdsHighestFirst

#### Scenario: No value, no level
- GIVEN the same column for a group whose value is null (a division by zero)
- WHEN the template renders
- THEN that row has no level for the column, and the render does not fail
- @e2e exclude behaviour with no screen of its own, asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportGroupedColumnThresholdsTest::testEachRowCarriesTheLevelItsValueReaches

#### Scenario: Malformed thresholds are refused
- GIVEN a column whose thresholds have an entry without `level` or a non-numeric `min`
- WHEN the section is checked
- THEN it is refused before any data is read, with a message naming the column
- @e2e exclude behaviour with no screen of its own, asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportGroupedColumnThresholdsTest::testMalformedThresholdsAreRefusedNamingTheColumn and ::testAThresholdWithoutLevelIsRefused

#### Scenario: A section without thresholds is unchanged
- GIVEN a grouped section whose calculated columns declare no thresholds
- WHEN the template renders
- THEN its table holds only `columns` and `rows`, as before
- @e2e exclude behaviour with no screen of its own, asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportGroupedColumnThresholdsTest::testATableWithoutThresholdsIsAsBefore

#### Scenario: The writers show the level
- GIVEN a grouped section with a levelled column `utilization`
- WHEN it renders as csv, xlsx, ods, html or pdf
- THEN a column `utilization level` follows `utilization` and holds each row's level, empty where the value has none; the json output carries `levels` and `thresholds`
- @e2e exclude behaviour with no screen of its own, asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportGroupedColumnThresholdsTest::testTheWritersTableHasALevelColumnAfterEachLevelledColumn and ::testTheHtmlWriterShowsTheLevelNextToTheValue
