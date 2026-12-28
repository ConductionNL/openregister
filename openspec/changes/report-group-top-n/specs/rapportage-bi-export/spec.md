## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates

A grouped section MAY set `orderBy` (`value` or `key`), `direction` (`asc` or `desc`), `limit` (a whole number of 1 or more) and `other` (a label, or false). The section's groups are ordered, the first `limit` are kept, and the rest are combined into one row labelled `other` (default `other`). Every writer renders that row like any other group.

#### Scenario: Top five
- @e2e exclude {no screen: a report template is ranked by the reporting service when it renders and no page shows or drives it; asserted by tests/Unit/Search/Service/Reporting/ReportGroupRankingTest.php::testTopFiveKeepsFiveInOrderAndSumsTheRestAsOther}
- **GIVEN** a grouped section with twenty groups
- **WHEN** the section orders by value, descending, with `limit: 5`
- **THEN** five groups appear in that order and one `other` row holds the sum of the rest

#### Scenario: Ties
- @e2e exclude {no screen: a report template is ranked by the reporting service when it renders and no page shows or drives it; asserted by tests/Unit/Search/Service/Reporting/ReportGroupRankingTest.php::testTiesAtTheCutAreOrderedByKey}
- **GIVEN** two groups with equal counts at the cut
- **WHEN** the section renders
- **THEN** the order is stable, by key

#### Scenario: Options the section cannot take are refused
- @e2e exclude {no screen: a template is checked when it is run and no page shows the refusal; asserted by tests/Unit/Search/Service/Reporting/ReportGroupRankingTest.php::testInvalidOptionsAreRefused}
- **GIVEN** a grouped section with an unknown `orderBy` or `direction`, a `limit` that is not a whole number of 1 or more, or a named `other` on a section that averages
- **WHEN** the template runs
- **THEN** it is refused before anything is read, with a message naming the option
