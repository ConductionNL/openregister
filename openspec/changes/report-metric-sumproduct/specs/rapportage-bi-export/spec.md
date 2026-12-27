## ADDED Requirements

### Requirement: A calculated metric MUST be able to sum the product of two fields
A calculated metric MUST support `SUMPRODUCT(field, field)`: the sum, over the section's objects, of the first number field times the second, read with the caller's rights. Divided by the sum of the second field it gives a weighted mean, such as the impressions-weighted average search position.

#### Scenario: An impressions-weighted mean position
- **GIVEN** a schema with objects `{position: 2, impressions: 10}`, `{position: 8, impressions: 30}` and `{position: 5}`
- **WHEN** a metric section with expression `SUMPRODUCT(position, impressions) / SUM(impressions)` renders
- **THEN** the value MUST be 6.5
- **AND** the object without `impressions` MUST add nothing to either sum
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportFieldProductTest::testTheProductOfTwoFieldsIsSummedWithTheCallersRights, ReportMetricExpressionTest::testSumProductOverSumIsTheWeightedMean and ReportSectionQueryDirectTest::testTheWeightedMeanPositionIsTheSectionsSingleMetric

#### Scenario: The caller's rights limit what is summed
- **GIVEN** a user who may read only some of those objects, or not one of the two properties
- **WHEN** the same section renders for that user
- **THEN** only the objects that user may read MUST be summed
- **AND** a property the user may not read MUST refuse the metric
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportFieldProductTest::testTheProductOfTwoFieldsIsSummedWithTheCallersRights and ReportFieldProductTest::testAPropertyTheCallerMayNotReadRefusesTheMetric

#### Scenario: A malformed SUMPRODUCT is refused
- **WHEN** a template uses `SUMPRODUCT(position)` or `SUMPRODUCT(position, 'x')`
- **THEN** parsing the expression MUST fail with a message naming the problem, and nothing is evaluated
- @e2e exclude parser behaviour, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportMetricExpressionTest::testAnExpressionOutsideTheGrammarIsRefused
