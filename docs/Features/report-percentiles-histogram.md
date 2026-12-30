# Report percentiles and histograms

A throughput time or an age is rarely spread evenly, so a report template can show its median, a percentile and a histogram instead of only an average.

```json
{
  "name": "Throughput",
  "dataSource": { "register": "cases", "schema": "case", "filters": { "status": "closed" } },
  "dateField": "closedAt",
  "sections": [
    { "key": "median", "type": "metric", "title": "Median throughput (days)", "expression": "MEDIAN(DATEDIFF(closedAt, startedAt))", "decimals": 1 },
    { "key": "p90", "type": "metric", "title": "P90 throughput (days)", "expression": "P90(DATEDIFF(closedAt, startedAt, 'days'))", "decimals": 1 },
    {
      "key": "age",
      "type": "histogram",
      "title": "Age of open cases",
      "dates": { "later": "TODAY", "earlier": "startedAt", "unit": "days" },
      "buckets": [7, 30, 90]
    }
  ]
}
```

- **`MEDIAN` and `P<n>`.** `MEDIAN(x)` and `P1(x)` to `P99(x)` take a numeric field or a `DATEDIFF(later, earlier[, unit])`. The value is interpolated between the two nearest ranks, as a spreadsheet's PERCENTILE.INC does: the median of 1, 2, 3, 4 is 2.5.
- **Histogram.** A `histogram` section names a numeric `field`, or `dates` with `later`, `earlier` and an optional `unit` (`days` by default). `buckets` lists ascending bounds. A bucket counts from its lower bound (included) up to its upper bound (not included): over a field, `[7, 30, 90]` gives the buckets `under 7`, `7 to under 30`, `30 to under 90` and `90+`. A date difference is rounded down to whole units first, so a case 7.2 days old is 7 days old, and its buckets are labelled as whole ranges: `under 7`, `7-29`, `30-89` and `90+`. Every object with a value is counted in exactly one bucket. A histogram whose `buckets` are not ascending numbers, or that names neither a `field` nor `dates`, is refused with `400` before anything is read.
- **TODAY.** As a date field, `TODAY` is the moment the report runs, so `DATEDIFF(TODAY, startedAt)` is an age. It is taken once per read, so every object's age is measured from the same moment.
- An object without the field or without either date is left out. The objects are read with the rights of whoever runs the report.
- A histogram comes out as a grouped table in csv, xlsx, ods, html and pdf.
