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

## A figure carried from period to period, and flags

A grouped section with `years` and `metrics` can carry a balance from one period into the next:

```json
{
  "key": "reserves", "type": "grouped", "groupBy": "reserve", "years": 5,
  "metrics": [
    { "metric": "sum", "field": "opening", "as": "opening" },
    { "metric": "sum", "field": "closing", "as": "closing" },
    { "metric": "max", "field": "floor", "as": "floor" },
    { "metric": "max", "field": "openingBalance", "as": "openingBalance" }
  ],
  "carry": { "into": "opening", "from": "closing", "start": "openingBalance" },
  "flags": [ { "name": "underFloor", "left": "closing", "op": "<", "right": "floor" } ]
}
```

- `carry` sets each group's `into` figure to its `from` figure in the period before. The oldest period opens on the group's `start` figure, or on zero when there is no `start` or the group has no value for it. Periods added by `compareWithPreviousYear` or `compareWithPreviousPeriod` are not part of the chain.
- `flags` adds a column per flag to every row, true when `left op right` holds and false when it does not or either figure is absent. `op` is one of `<`, `<=`, `>`, `>=`, `=`, `!=`.
- Figures are the section's `metrics`, by their `as`. A field of the group, such as a reserve's floor, enters as a metric over that field (`max` of `floor`).
- A `carry` without `years`, a `carry` or a flag naming a figure that is not one of the section's metrics, a flag without a name, left or right, and an unknown `op` are refused before anything is read, so a typo in a flag is an error rather than a column that is always false.
- `carry` and `flags` need the section's own `metrics`. They are refused on a section without them, on a pivot (`columnBy`) and with `missingFromPeriod`, where there is no metrics table for them to work on.

## A template without a date window

Some objects have no date of their own. A ledger line, for example, belongs to a fiscal period through a `periodId`, while its posting date sits on its transaction. Set `dateField` to `none` and the render applies no date window: every object the filters and the reader's rights select is counted, whatever its creation date.

```json
{
  "name": "Trial balance",
  "dateField": "none",
  "parameters": [{ "name": "periodId", "required": true }],
  "dataSource": { "register": "books", "schema": "line", "filters": { "periodId": { "$param": "periodId" } } },
  "sections": [{ "key": "accounts", "type": "grouped", "groupBy": "account", "metric": "sum", "field": "amount" }]
}
```

A section can also set `dateField: none` for itself. A render still names a year or a date range, as every render does, and a schedule still stores its period; neither narrows what such a template counts. The sections of such a template name no period: the subtitle of a section counted without a date window is empty, so a reader does not take its figures as limited to the dates the render was asked for.

Options that need a date are refused before anything is read: `compareWithPreviousPeriod`, `compareWithPreviousYear`, `years`, `interval` and a `series` section.
