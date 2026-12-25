# Pivots and several metrics in a report section

A grouped section can group by two fields, or list several metrics per group. Both render as a table in every format.

## Pivot: cases per type and month

```json
{ "key": "per-type-month", "type": "grouped", "title": "Cases per type and month", "groupBy": ["type", "month"], "rowLabel": "Type" }
```

The first field gives the rows and the second the columns. Every cell holds the metric for that pair (a count unless the section names `metric` and `field`). The table ends with a total per row, a total per column and a grand total. The engine computes the totals over the data, so they are right for averages, minimums and maximums as well. An empty cell holds 0 for a count or a sum, and nothing for the other metrics.

A pivot takes one metric, and at most two grouping fields.

## Several metrics per group

```json
{
  "key": "per-channel",
  "type": "grouped",
  "title": "Per channel",
  "groupBy": "channel",
  "metrics": [
    { "metric": "count", "label": "Cases" },
    { "metric": "avg", "field": "duration", "label": "Average duration" },
    { "metric": "sum", "field": "amount", "label": "Amount" }
  ]
}
```

Each group is one row, with one column per metric in the order listed. A metric is `count`, `sum`, `avg`, `min` or `max`; all but `count` name their `field`. `label` is the column heading and defaults to `as`, which defaults to the metric and field (`avg_duration`).
