## ADDED Requirements

### Requirement: A report condition can compare against the render moment in hours

A report template's condition SHALL accept the operand `NOW`, the render moment, optionally followed by `- <n>h` or `+ <n>h` with a whole number of hours. A comparison with `NOW` SHALL compare timestamps. A field value that holds a date without a time SHALL count as midnight in the instance's default time zone (UTC on Nextcloud), as every date comparison of the engine reads it. Comparisons with `TODAY`, `PERIOD_START` and `PERIOD_END` SHALL keep comparing calendar days.

#### Scenario: A run running for more than six hours is listed
- **GIVEN** a rows section with the condition `status = 'running' AND startedAt < NOW - 6h`
- **AND** run A started at 00:30 and run B at 01:30, both still `running`
- **WHEN** the template renders at 07:00
- **THEN** the section lists run A and not run B
- @e2e exclude engine behaviour with no screen of its own; asserted by ReportCondition unit tests

#### Scenario: Existing day comparisons are unchanged
- **GIVEN** a template whose conditions use `TODAY`, `PERIOD_START` or `PERIOD_END`
- **WHEN** it renders after this change
- **THEN** its output is the same as before
- @e2e exclude engine behaviour with no screen of its own; asserted by the existing ReportCondition unit tests

### Requirement: A grouped section can list the keys missing from the period

A grouped section with `compareWithPreviousPeriod: true` SHALL accept `missingFromPeriod: true`. It SHALL then list only the group keys that have at least one counted object in the previous period and none in the period, each with its count in the previous period.

#### Scenario: A synchronization that stopped running is listed
- **GIVEN** a grouped section by `synchronization` with `compareWithPreviousPeriod: true` and `missingFromPeriod: true`
- **AND** synchronization A has runs in the previous period and none in the period, and synchronization B has runs in both
- **WHEN** the template renders
- **THEN** the section lists A with its previous-period count, and does not list B
- @e2e exclude engine behaviour with no screen of its own; asserted by the grouped-section unit tests
