## ADDED Requirements

### Requirement: A report MUST be able to sum a per-object expression over the report period
A report condition MUST accept `PERIOD_START` and `PERIOD_END`, the first and last day of the report period. A per-object expression MUST accept `MONTHS_IN_PERIOD(start, end)`, the months of the period an object's own date range covers. A calculated metric MUST accept `SUMEXPR(expression)`, and a total, grouped or pivot section MUST accept `metric: "sumexpr"` with an `expression`: the sum, over the section's (or group's, or cell's) objects, of that expression, read with the caller's rights.

#### Scenario: A condition names the period's bounds
- **GIVEN** a template over objects with a `startDate` and an optional `endDate`, rendered for 2026-01-01 to 2026-12-31
- **WHEN** a section counts with the condition `(startDate IS NULL OR startDate <= PERIOD_END) AND (endDate IS NULL OR endDate >= PERIOD_START)`
- **THEN** every object whose date range overlaps the period MUST be counted once, and no other
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportConditionTest::testThePeriodBoundsSelectTheRangesThatOverlapIt and ReportConditionTest::testWithoutAPeriodItsBoundsCompareFalse

#### Scenario: Months of the period an object's date range covers
- **GIVEN** an object with `startDate` 2026-07-01 and no `endDate`, rendered for the calendar year 2026
- **WHEN** an expression uses `MONTHS_IN_PERIOD(startDate, endDate)`
- **THEN** it MUST be 6: a month counts when the range overlaps any day of it, an empty start or end is open, and the result is 0 to 12 for a year
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportPeriodMonthsTest::testMonthsOfTheYearARangeCovers and ReportObjectExpressionTest::testTheCommutingFormulaOfOneEmployee

#### Scenario: Sum a per-object expression, grouped
- **GIVEN** a grouped section by `transportMode` with a column per `fuelType` and the metric `sumexpr` with expression `distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60`, filtered on status approved or ended
- **WHEN** the template renders
- **THEN** each cell MUST be the sum of the expression over the objects in that cell
- **AND** an object missing a number MUST add nothing
- **AND** the result MUST equal the app's own calculation on the same fixture
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportExpressionSumTest::testAPivotSectionSumsTheExpressionPerCell, ReportExpressionSumTest::testTheSumIsGroupedByOneField, ReportExpressionSumTest::testTheCommutingKilometresAreSummedOverTheObjects and ReportSectionQueryDirectTest::testASumExpressionIsSummedOverThePeriodWithThePeriodItself

#### Scenario: Rights apply
- **GIVEN** a user who may read only some objects, or not a field the expression uses
- **WHEN** that user renders the template
- **THEN** objects the user may not read MUST add nothing
- **AND** a field the user may not read MUST refuse the section, as an aggregation over it is refused
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportExpressionSumTest::testAFieldTheCallerMayNotReadRefusesTheMetric and ReportExpressionSumTest::testTheCommutingKilometresAreSummedOverTheObjects (the search runs with the caller's rights)

#### Scenario: A malformed expression is refused
- **WHEN** a template uses `SUMEXPR()`, an unclosed bracket, a quoted value or `MONTHS_IN_PERIOD` with one field
- **THEN** parsing MUST fail with a message naming the problem, and nothing is evaluated
- @e2e exclude parser behaviour, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportObjectExpressionTest::testAMalformedSumExpressionIsRefused
