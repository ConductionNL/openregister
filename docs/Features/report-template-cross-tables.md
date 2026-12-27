# Report template cross tables

A grouped section can count over two fields at once. `groupBy` gives the rows, `columnBy` the columns.

```json
{
  "key": "casesPerTypeAndMonth",
  "type": "grouped",
  "title": "Cases per type and month",
  "groupBy": "type",
  "columnBy": "month",
  "metric": "count"
}
```

Every format (csv, xlsx, ods, html and pdf) shows it as a cross table:

| type     | 2026-01 | 2026-02 | Total |
| -------- | ------- | ------- | ----- |
| question | 2       | 1       | 3     |
| complaint| 4       | 0       | 4     |
| Total    | 6       | 1       |       |

- One row per `groupBy` value, in the order of `rows` when the section lists them, then the rest.
- One column per `columnBy` value, and a `Total` column with the row totals.
- The last row holds the column totals.
- A pair without objects is 0 for count and sum, and empty for avg, min and max.
- The corner stays empty: no single grand total is right for every metric.

The totals are queries of their own, so they are right for any metric, not only count and sum.
