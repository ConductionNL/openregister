# Tasks

- [x] 1. `ReportSectionSource` reads `cumulative` from the section, the data source or the template
- [x] 2. `ReportPeriod::narrow` caps only the upper end for a cumulative source; every caller passes the source's flag
- [x] 3. Unit tests for both, and the key in `docs/Features/report-template-periods.md`
- [x] 4. A section-level test (`ReportSectionSpanTest`): the filter a cumulative section is counted with has no period start, and the section's own `gte` and an earlier own `lt` survive
