# Several metrics in a report section

A grouped section can list several metrics per group. It renders as a table in every format. Cross tables (two grouping fields) use the separate `columnBy` key and are described with that feature.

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
