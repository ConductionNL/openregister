# Tasks

- [x] 1. `ReportSectionSource` reads `cumulative` from the section, the data source or the template
- [x] 2. `ReportPeriod::narrow` caps only the upper end for a cumulative source; every caller passes the source's flag
- [x] 3. Unit tests for both, and the key in `docs/Features/report-template-periods.md`
- [x] 4. A render test: a cumulative section counts an object stored before the period, and a section's own `gte` survives
