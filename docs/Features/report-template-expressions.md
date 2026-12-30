# Report template expressions per object

Some figures are not a count or a sum of one field, but a value worked out for each object and then added up. The WPM commuting kilometres are one: for each employee, the one-way distance times the days per week, times the months of the year they commuted, times 214 / 60.

## Sum an expression

A section with `metric: "sumexpr"` and an `expression` adds up that expression over its objects:

```json
{
  "key": "commuting",
  "type": "grouped",
  "title": "Commuting kilometres",
  "groupBy": "transportMode",
  "columnBy": "fuelType",
  "metric": "sumexpr",
  "expression": "distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60"
}
```

It works on `total`, `grouped` and cross-table (`columnBy`) sections. Each row, column and cell is the sum over its own objects.

Inside a calculated metric (`type: "metric"`) the same sum is `SUMEXPR(...)`, so it can be combined with other calls:

```json
{ "type": "metric", "key": "kmPerEmployee", "expression": "SUMEXPR(distanceKmOneWay * daysPerWeek) / COUNT(*)" }
```

An expression may use numbers, fields (also `@self.<name>`), `+ - * /`, brackets and `MONTHS_IN_PERIOD`. An object whose value is empty adds nothing: a field that is missing or not a number, or a division by zero.

## Months in the period

`MONTHS_IN_PERIOD(startDate, endDate)` is the number of months of the report period that the object's own date range covers.

- A month counts when the range touches any day of it.
- An empty start or end is open: an employee without an end date counts to the end of the period.
- For a calendar year the result is 0 to 12.

For the year 2026, an employee who started on 1 July 2026 and has no end date counts 6 months.

## The period's first and last day in a condition

`PERIOD_START` and `PERIOD_END` are the first and last day of the period the report is rendered for. They compare as calendar days, like `TODAY`. The people employed during the year are:

```
(startDate IS NULL OR startDate <= PERIOD_END) AND (endDate IS NULL OR endDate >= PERIOD_START)
```

## Rights

The objects are read with the rights of the person who renders the report. Objects they may not read add nothing. A field in the expression they may not read refuses the section, as a sum over that field would be refused.
