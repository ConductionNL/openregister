## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates

A template MAY set `result` (`register`, `schema`). Each run of such a template, rendered or scheduled, stores one object in that schema holding the template, the period, the parameters, the format and the figures of every section. The figures are a copy: later changes to the data do not change a stored result.

#### Scenario: Result stored
@e2e exclude report rendering has no UI; covered by tests/Unit/Search/Service/Reporting/ReportResultStoreTest.php and ReportTemplateGeneratorTest.php
- **GIVEN** a template with a result schema
- **WHEN** it renders or its schedule runs
- **THEN** an object is created with the template, the period, the parameters and the figures

#### Scenario: Stored results are not changed
@e2e exclude report rendering has no UI; covered by tests/Unit/Search/Service/Reporting/ReportResultStoreTest.php
- **GIVEN** a stored result
- **WHEN** the underlying data changes later
- **THEN** the stored object keeps its figures

#### Scenario: No result block, no object
@e2e exclude report rendering has no UI; covered by tests/Unit/Search/Service/Reporting/ReportResultStoreTest.php
- **GIVEN** a template without `result`
- **WHEN** it renders
- **THEN** no object is stored
