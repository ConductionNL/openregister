## ADDED Requirements

### Requirement: A scheduled template can run over the last hours

A scheduled report of kind `report-template` SHALL accept the period `last-hours` with the option `hours`, a whole number from 1 to 168. Its run SHALL render the template over the `hours` hours before the run's moment, filtering the template's `dateField` on that exact start and exclusive end. A section that compares with the previous period SHALL compare with the same number of hours just before it. Saving `last-hours` without a valid `hours` SHALL be refused with a message naming `options.hours`. The other periods SHALL keep filtering on whole days.

#### Scenario: A morning run counts the last 24 hours
- **GIVEN** a scheduled report of kind `report-template` with options `period: "last-hours"` and `hours: 24`
- **WHEN** it runs at 07:00
- **THEN** the template renders over the 24 hours before 07:00, and a section with `compareWithPreviousPeriod` compares with the 24 hours before that
- @e2e exclude engine behaviour with no screen of its own; asserted by ReportPeriod and ScheduledTemplateReport unit tests

#### Scenario: Hours outside the range are refused
- **GIVEN** options with `period: "last-hours"` and `hours` missing, below 1 or above 168
- **WHEN** the report is saved
- **THEN** it is refused with a message naming `options.hours`
- @e2e exclude option validation with no screen of its own; asserted by ScheduledTemplateReport unit tests

#### Scenario: NOW stays the run's moment
- **GIVEN** a section condition with `NOW - 6h`
- **WHEN** the template renders over the last 24 hours
- **THEN** `NOW` is the run's moment, as for the other periods
- @e2e exclude engine behaviour with no screen of its own; asserted by the existing ReportCondition unit tests
