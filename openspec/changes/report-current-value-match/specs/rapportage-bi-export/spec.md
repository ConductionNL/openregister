## ADDED Requirements

### Requirement: A report section MAY count a row only when it meets a related object's current value

A `total` or `grouped` section that declares `currentValue` SHALL count a row only when the related object it matches exists and the row's `compare.field` meets that object's `compare.relatedField` by `compare.operator` (`>=` or `=`). The section SHALL count rows; a `metric` or `field` on it SHALL NOT be read. The related objects SHALL be read once per render. Both schemas SHALL be read with the caller's rights through the report read guard, and a malformed declaration SHALL be refused before anything is read.

#### Scenario: A row counts only when it meets the related object's current value
@e2e exclude report rendering has no UI; covered by tests/Unit/Search/Service/Reporting/ReportCurrentValueFilterTest.php

- **GIVEN** completions with `lessonSlug`, `locale` and `lessonVersion`, and lessons with `slug`, `locale` and `version`
- **WHEN** the section declares that a completion counts only when its `lessonVersion` is at least the `version` of the lesson with the same slug and locale
- **THEN** completions of an older lesson version are left out of the figure

#### Scenario: A row without a related object is left out
@e2e exclude report rendering has no UI; covered by tests/Unit/Search/Service/Reporting/ReportCurrentValueFilterTest.php

- **GIVEN** a completion whose lesson no longer exists
- **WHEN** the same section renders
- **THEN** that completion is not counted

#### Scenario: Existing templates are unchanged
@e2e exclude report rendering has no UI; covered by tests/Unit/Search/Service/Reporting/ReportSectionQueryDirectTest.php

- **GIVEN** the shipped report templates
- **WHEN** they render before and after the change
- **THEN** every figure is the same, and the user's read rights still limit what is counted, on both schemas
