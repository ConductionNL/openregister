# Report period options

## Why

A report template renders over one period and can only add the same period one year earlier. Financial and trend reports need the period their readers work in: the quarter before this one, several years side by side, and a fiscal year that does not start in January. Shillinq, pipelinq and learniq need these for their templates (ConductionNL/openregister#17176, engine extension E11, first half).

## What changes

- A section with `compareWithPreviousPeriod: true` is followed by the period of the same length just before the requested one.
- A section with `years: N` (1 to 20) shows the same days in N years, oldest first.
- A template may declare `fiscalYearStart` (a month, 1 to 12), and a render request may ask for a `fiscalYear`, named after the year it ends in.
- A section limited with `within` refuses these options, as it already refuses `compareWithPreviousYear`.

Templates without these options render as before.

## Impact

- `ReportPeriod` gains `previousPeriod()` and `years()`; the new `ReportFiscalYear` turns a fiscal year number into its period.
- `ReportTemplateGenerator` renders the extra periods for every section type; each period is its own block, so every writer shows it.
- `ReportTemplateController` reads `fiscalYear`.
- Documentation: `docs/Features/report-template-periods.md`.
