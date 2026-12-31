## ADDED Requirements

### Requirement: A report template MAY render without a date window

A report template, or one of its sections, whose `dateField` is `none` MUST count every object its filters and the reader's rights select, whatever its creation date, and MUST refuse the options that need a date before anything is read.

#### Scenario: A template without a date window counts every selected object
- GIVEN a template whose `dateField` is `none` and whose filters select objects by a parameter such as `periodId`
- WHEN it renders, with or without a year, fiscal year or date range
- THEN every object the filters and the reader's rights select is counted, whatever its `@self.created`
- @e2e exclude a render contract with no screen of its own; covered by tests/Unit/Search/Service/Reporting/ReportDateWindowTest.php::testWithoutADateWindowTheFilterIsLeftAsItIs and tests/Unit/Search/Service/Reporting/ReportTemplateGeneratorTest.php::testATemplateWithoutADateWindowCountsWithoutAPeriodFilter

#### Scenario: Period options that need a date are refused
- GIVEN a template whose `dateField` is `none`
- WHEN a section asks for `compareWithPreviousPeriod`, `compareWithPreviousYear`, `years` or a `series` interval
- THEN the template is refused before anything is read, with a message naming the option
- @e2e exclude a validation contract with no screen of its own; covered by tests/Unit/Search/Service/Reporting/ReportDateWindowTest.php::testADatedOptionIsRefusedBeforeAnythingIsRead and tests/Unit/Search/Service/Reporting/ReportTemplateGeneratorTest.php::testATemplateWithoutADateWindowRefusesAComparisonBeforeReading

#### Scenario: A schedule runs a template without a date window
- GIVEN a scheduled template report on such a template
- WHEN the schedule runs
- THEN it renders with its stored parameters and no relative period is applied
- @e2e exclude a background job with no screen of its own; covered by tests/Unit/Search/Service/Reporting/ReportDateWindowTest.php::testAScheduleRendersItWithItsParametersAndNoWindowApplies
