## Tasks

- [x] 1. OpenSpec change: proposal, design and spec delta with the story's scenarios.
- [x] 2. `ReportSectionWithin::computingOrder` validates `within` targets and resolves the computing order; a cycle, a missing or non-grouped target, and `within` with `compareWithPreviousYear` are refused before anything is read. (`WITHIN` and `GROUPS` targets come with task 4.)
- [x] 3. The generator keeps each rendered section's group keys by section key for one render; `ReportSectionWithin::limited` limits a section's groups to the named keys and adds `withinCount`.
- [x] 4. `ReportMetricExpression` accepts `WITHIN(key)` and `GROUPS(key)`; `ReportSectionQuery::metricData()` reads them from the rendered sections; an empty set has no value.
- [x] 5. Tests for each scenario: `ReportSectionWithinTest`, `ReportMetricExpressionTest` and `ReportTemplateGeneratorTest::testASectionLimitedToAnotherSectionAndAShareOfItsSet`; the existing generator tests show templates without `within` render as before.
