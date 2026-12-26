## ADDED Requirements

### Requirement: A report template may use the previous period, several years and a fiscal year

A report section MAY declare `compareWithPreviousPeriod: true`; it MUST then be followed by the same section over the period of the same length that ends the day before the requested period starts. A period of whole months MUST step back by the same number of whole months; any other period MUST step back by its number of days. A section MAY declare `years`, a whole number from 1 to 20; it MUST then show the same section over the same days in that many years, oldest first, the requested period last. A template MAY declare `fiscalYearStart`, a month from 1 to 12 (January when absent), and a render request MAY name a `fiscalYear`; the period MUST then run from the first day of that month up to and including the day before it one year later, named after the year it ends in. Each period MUST be its own block labelled with its period, for every section type and every writer. A `years` value outside 1 to 20, a `fiscalYearStart` outside 1 to 12, and these options on a section limited with `within` MUST be refused before anything is read. Templates without these options MUST render as before.

#### Scenario: Previous period
- GIVEN a quarter report
- WHEN previous period is requested
- THEN the figures of the preceding quarter appear next to the current ones

#### Scenario: Multi-year
- GIVEN a template with `years: 5`
- WHEN it renders
- THEN five yearly blocks appear, oldest first

#### Scenario: Fiscal year
- GIVEN a fiscal year starting 1 July
- WHEN the report for fiscal 2026 renders
- THEN it covers 1 July 2025 up to and including 30 June 2026
