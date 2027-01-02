## ADDED Requirements

### Requirement: A section without a date window MUST NOT name a period

A report section counted without a date window (`dateField` is `none` on the template or the section) MUST NOT name the requested range in its subtitle or in the json `period`. A dated section MUST keep naming its period.

#### Scenario: A section without a date window names no period
- GIVEN a template whose `dateField` is `none`
- WHEN it renders over a date range, in any format
- THEN no section's subtitle or json `period` names that range; the json `period` is empty
- @e2e exclude a render contract with no screen of its own; covered by tests/Unit/Search/Service/Reporting/ReportTemplateGeneratorTest.php::testASectionWithoutADateWindowNamesNoPeriod

#### Scenario: A dated section still names its period
- GIVEN a template with a date property
- WHEN it renders
- THEN each section names its period as it does today
- @e2e exclude a render contract with no screen of its own; covered by tests/Unit/Search/Service/Reporting/ReportTemplateGeneratorTest.php::testADatedSectionStillNamesItsPeriod
