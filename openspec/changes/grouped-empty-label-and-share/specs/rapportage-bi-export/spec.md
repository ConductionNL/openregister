## ADDED Requirements

### Requirement: A grouped section names its empty group and gives each group's share

A grouped report section MUST count the objects without a value in its
`groupBy` field (missing, null or an empty string) in one group labelled with
its `emptyLabel` when it sets one. A grouped count section that sets
`share: true` MUST give every group its count divided by the section's total,
rounded to four decimals, and 0 when the section has no objects. A section that
asks a share of another metric MUST be refused with a message naming it.

#### Scenario: The empty group carries its label

- **GIVEN** a grouped section with `emptyLabel` "Unassigned"
- **WHEN** some objects have no value in the `groupBy` field
- **THEN** they count in one group labelled "Unassigned", and without `emptyLabel` the groups stay as the runner gives them

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportGroupSharesTest.php::testTheGroupsWithoutAValueCountUnderTheEmptyLabel (phpunit)

#### Scenario: Every group carries its share

- **GIVEN** a grouped count section with `share: true`
- **WHEN** it renders
- **THEN** every group carries its count over the section's total, rounded to four decimals, the empty group included, and a section without objects gives 0

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportGroupSharesTest.php::testEveryGroupCarriesItsShareOfTheSection (phpunit)

#### Scenario: A share of another metric is refused

- **GIVEN** a grouped section with `share: true` and a metric other than count
- **WHEN** it renders
- **THEN** it is refused with a message naming the section

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportGroupSharesTest.php::testAShareOfAnotherMetricIsRefused (phpunit)
