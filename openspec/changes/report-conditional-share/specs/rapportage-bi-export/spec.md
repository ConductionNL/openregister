## ADDED Requirements

### Requirement: A grouped section gives each group the share of a conditional count

A grouped report section with a `condition` that sets `conditionalShare: true`
MUST give every group `count` (the objects of the group the reading user may
read), `conditionalCount` (those that meet the condition) and
`conditionalShare` (`conditionalCount` divided by `count`, rounded to four
decimals, and 0 for a group with no objects), in the JSON output. `value` MUST
stay the conditional count. The option MUST be refused, before anything is read,
on a section that is not grouped, has no `condition`, or sets `emptyLabel` or
`limit`, and when its value is not true or false.

#### Scenario: The share of a conditional count per group

- **GIVEN** a grouped count section with the condition `status = late` and `conditionalShare: true`
- **WHEN** the template renders
- **THEN** each group carries `count`, `conditionalCount` and `conditionalShare` (the conditional count over the group's count, 0 for an empty group), in the JSON output

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportSectionConditionTest.php::testConditionalShareGivesEachGroupItsCountsAndShare (phpunit)

#### Scenario: Read rights limit both counts

- **GIVEN** a caller who may read only part of a group
- **WHEN** the section renders
- **THEN** `count`, `conditionalCount` and `conditionalShare` are over the readable objects only, because both come from the objects the row reader gives that caller

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportConditionCountTest.php::testGroupTotalsCountTheReadableObjectsAndThoseMeetingTheCondition (phpunit)

#### Scenario: The option is refused where a group has no counts of its own

- **GIVEN** `conditionalShare: true` on a section without a condition, on a metric section, or together with `emptyLabel` or `limit`
- **WHEN** the template is checked
- **THEN** it is refused with a message naming the section

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportSectionConditionTest.php::testConditionalShareIsRefusedWhereItCannotBeGiven (phpunit)
