## Tasks

- [x] 1. OpenSpec change `report-period-options` against `rapportage-bi-export` with the story's scenarios.
- [x] 2. Add previous period, multi-year and fiscal year start to the period model (`ReportPeriod::previousPeriod()` and `years()`, `ReportFiscalYear`, and `fiscalYear` in `ReportTemplateController`).
- [x] 3. Cover every section type: the generator renders the extra periods through the same path for total, grouped, series and metric sections; `within` refuses the new options.
- [x] 4. Unit tests for every scenario: `ReportPeriodTest`, `ReportFiscalYearTest`, `ReportTemplateGeneratorTest`, `ReportTemplateControllerTest`, `ReportSectionWithinTest`.
- [x] 5. Update the template documentation with an example: `docs/Features/report-template-periods.md`.
