## ADDED Requirements

### Requirement: Calculated metrics MUST combine aggregations per group and annualise
A `metric` section MAY name `groupBy`; its expression is then evaluated per value of that field, with every aggregation in it grouped on that field and run once. A group an aggregation has no row for counts as 0, and a division by zero is empty for that group. `ANNUALISE(expr [, period])` multiplies its expression by 12 for `'month'` (the default), 4 for `'quarter'` and 52 for `'week'`. The result rounds to the section's `decimals`. No part of an expression is evaluated as code.

#### Scenario: Ratio between groups
- GIVEN counts of won and of all leads
- WHEN a computed metric `COUNT(status='won') / COUNT(*) * 100` is configured with `groupBy: owner`
- THEN the ratio appears per group with the configured precision, and a division by zero shows as empty
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportComputedMetricsTest::testARatioBetweenGroupsAppearsPerGroupAndADivisionByZeroIsEmpty

#### Scenario: Amount times rate
- GIVEN a sum of hours and a rate field
- WHEN a computed metric `SUM(hours) * AVG(rate)` with `decimals: 2` multiplies them
- THEN the result is correct to the cent
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportComputedMetricsTest::testAnAmountTimesARateIsCorrectToTheCent

#### Scenario: Annualise
- GIVEN a monthly recurring amount
- WHEN the annualise function is applied
- THEN the value is twelve times the monthly figure
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportComputedMetricsTest::testAnnualiseIsTwelveTimesTheMonthlyFigure
