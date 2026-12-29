## ADDED Requirements

### Requirement: A report template can list the instance's hardening controls
A report template MAY set `dataSource.type` to `hardeningControls`. Its sections MUST then read the controls in force at the render moment, as the hardening report names them, and MUST ignore the template's period. A `rows` section MUST list one row per control with the fields of the hardening report's control rows (`id`, `title`, `category`, `source`, `unit`, `value`, `floor`, `comparator`, `state`, `meetsFloor`, and `note` when set), in the catalogue's order. A `total` section MUST count the controls that pass its filters. Filters MAY name `meetsFloor`, `state`, `category`, `source` and `id`; a filter on another field, a grouping and any other section type MUST be refused with 400. Only an administrator MAY render such a template.

#### Scenario: The template gives the same figures
- GIVEN an instance whose controls the hardening report code reads, with one control below its floor and the password policy app not running
- WHEN the template `hardening-report` renders through the engine
- THEN its control rows, failing list and failing count equal the old `HardeningReportService::report()` output for the same instance
- @e2e exclude {engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportHardeningParityTest::testTheTemplateGivesTheSameFiguresAsTheOldReport}

#### Scenario: Failing controls are counted
- GIVEN controls of which two do not meet their floor
- WHEN a total section with `filters: {meetsFloor: false}` renders
- THEN the count is 2
- @e2e exclude {engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportHardeningControlsTest::testFailingControlsAreCounted}

#### Scenario: An unknown field is refused
- GIVEN a hardeningControls section that filters on `register`
- WHEN the template renders
- THEN the render is refused with 400 naming the field
- @e2e exclude {engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportHardeningControlsTest::testAnUnknownFilterFieldIsRefusedNamingIt}

#### Scenario: Only administrators read the controls
- GIVEN a reader who is not an administrator
- WHEN a `hardeningControls` template renders
- THEN it is refused
- @e2e exclude {engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportHardeningControlsTest::testOnlyAdministratorsReadTheControls}
