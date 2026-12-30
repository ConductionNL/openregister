# Report template periods

A report renders over one period. Three options set which period that is, and which periods appear beside it.

```json
{
  "name": "Annual figures",
  "fiscalYearStart": 7,
  "dataSource": { "register": "cases", "schema": "case" },
  "sections": [
    { "key": "total", "type": "total", "title": "Cases", "compareWithPreviousPeriod": true },
    { "key": "per-type", "type": "grouped", "groupBy": "caseType", "years": 5 }
  ]
}
```

## The period itself

Render with `dateRange` (`{ "from": "2026-04-01", "to": "2026-06-30" }`), with a calendar `year`, or with a `fiscalYear`:

```
POST /api/reports/generate
{ "templateId": "<template>", "fiscalYear": 2026, "format": "pdf" }
```

A fiscal year starts on the first day of the template's `fiscalYearStart` month (1 to 12, January when absent) and is named after the year it ends in. With `fiscalYearStart: 7`, fiscal 2026 runs from 1 July 2025 up to and including 30 June 2026.

## Periods beside it

- `compareWithPreviousPeriod: true` follows the section with the period of the same length just before it. A period of whole months steps back by whole months, so the quarter before April to June is January to March. Any other period steps back by its number of days.
- `compareWithPreviousYear: true` follows the section with the same days one year earlier.
- `years: 5` shows the section for the same days in five years, oldest first, the requested year last. `years` is a whole number from 1 to 20.

Each period is its own block in the report, labelled with its period, so every format (csv, xlsx, ods, html, pdf and json) shows them. A section limited to another section with `within` cannot use these options.

## Counting everything up to a date

A balance to date, such as a balance sheet, counts every object up to the end of the period, whenever it was stored. Set `cumulative: true` on the template, its data source or one section. The period then caps only the upper end of the date field (`lt` the day after the period's end), and the section's own bounds on that field stay, a lower bound included. A section can switch it off again with `cumulative: false`. Without the key a section is narrowed to the whole period, as above.

```json
{
  "dateField": "postingDate",
  "cumulative": true,
  "dataSource": { "register": "shillinq", "schema": "GLLine" },
  "sections": [
    { "key": "assets", "type": "total" },
    { "key": "result-running", "type": "total", "filters": { "postingDate": { "gte": { "$param": "yearStart" } } } }
  ]
}
```
