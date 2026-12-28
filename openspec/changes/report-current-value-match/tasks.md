# Tasks: report-current-value-match

- [x] 1.1 `ReportCurrentValueRule` parses the declaration; `ReportCurrentValueFilter` reads the related objects once and keeps the rows that meet them.
- [x] 1.2 `ReportSectionQuery` counts the kept rows for `total` and `grouped` sections.
- [x] 1.3 A malformed `currentValue` is refused when the section renders, before any object is read.
- [x] 2.1 `ReportCurrentValueFilterTest` for each scenario; `ReportSectionQueryCurrentValueTest` for the section output and the refusal.
