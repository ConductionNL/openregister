## ADDED Requirements

### Requirement: The periodEnd operator gives the last day of a period
The calculation evaluator SHALL support a `periodEnd` operator that takes one operand, a quarter (`2026-Q3`), a month (`2026-07`) or a year (`2026`), and returns the last day of that period as `Y-m-d`. A value that is not a period, or an empty one, SHALL give `null` and SHALL NOT fail the save. The operator SHALL be listed by `GET /api/schemas/calculation-operators` with its argument and result type.

#### Scenario: A quarter period gets its last day
- **GIVEN** a schema with a calculation `periodEnd(plannedPeriod)` stored as `plannedPeriodEnd`
- **WHEN** an object is saved with `plannedPeriod` "2026-Q3"
- **THEN** `plannedPeriodEnd` is "2026-09-30"
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\PeriodEndTest::testPeriodGivesItsLastDay

#### Scenario: A month period gets its last day
- **GIVEN** the same calculation
- **WHEN** an object is saved with `plannedPeriod` "2028-02"
- **THEN** `plannedPeriodEnd` is "2028-02-29"
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\PeriodEndTest::testPeriodGivesItsLastDay

#### Scenario: A value that is not a period stores nothing
- **GIVEN** the same calculation
- **WHEN** an object is saved with `plannedPeriod` "soon" or empty
- **THEN** `plannedPeriodEnd` is null and the save succeeds
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\PeriodEndTest::testValueThatIsNotAPeriodGivesNull

#### Scenario: The operator is listed
- **WHEN** a caller reads `GET /api/schemas/calculation-operators`
- **THEN** `periodEnd` is listed with its argument and result type
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\PeriodEndTest::testOperatorIsListedInTheCatalogue
