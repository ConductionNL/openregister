## ADDED Requirements

### Requirement: A widget reads a report section of a chosen comparison period
Every comparison block of a section in the json document MUST carry `comparison`: `previous-period`, `previous-year`, or `earlier-year` for a block a `years` section shows ahead of the requested period. The block of the requested period MUST NOT carry it. `POST /api/reports/generate` with `format=json`, `section` and `period` MUST answer the block of that section whose `comparison` equals `period`. Without `period` it MUST answer the block of the requested period. A section without a block for that period MUST answer 404 with a message that names the section and the period.

#### Scenario: A widget reads the previous-year block of a section
- GIVEN a template whose section `result` has `compareWithPreviousYear: true`
- WHEN a json render asks for `section: result` and `period: previous-year`
- THEN the answer is the previous-year block of that section, not the current one
- @e2e exclude an HTTP contract read by a widget's endpointSource, with no screen of its own in this change; asserted by phpunit:Search\Controller\ReportTemplateControllerTest::testAWidgetReadsTheComparisonBlockThePeriodNames and Search\Service\Reporting\ReportJsonSectionTest::testAPeriodPicksThatComparisonBlock

#### Scenario: Without a period the current block is answered
- GIVEN the same template, or a section with `years: 2`
- WHEN a json render asks for `section: result` without a period
- THEN the answer is the block of the requested period
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportJsonSectionTest::testWithoutAPeriodTheRequestedBlockIsPickedEvenAfterAnEarlierYear and Search\Service\Reporting\ReportTemplateGeneratorTest::testEachComparisonBlockNamesItsComparisonAndTheRequestedBlockNone

#### Scenario: A period the section does not have is a 404
- GIVEN a section without `compareWithPreviousPeriod`
- WHEN a json render asks for it with `period: previous-period`
- THEN the answer is a 404 that names the section and the period
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Search\Controller\ReportTemplateControllerTest::testAPeriodTheSectionDoesNotHaveIsNotFoundAndNamed and Search\Service\Reporting\ReportJsonSectionTest::testAPeriodTheSectionDoesNotHaveIsNull
