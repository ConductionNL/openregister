# Time in status and transitions in a report template

A section can count how objects moved through a status field instead of counting the objects themselves. Name the field in `statusHistory`, on the template's `dataSource` or on one section:

```json
{
  "name": "Throughput of complaints",
  "dataSource": { "register": "zaken", "schema": "klachten", "statusHistory": "status" },
  "sections": [
    { "title": "Average days per status", "type": "grouped", "groupBy": "status", "metric": "avg", "durationUnit": "days" },
    { "title": "Transitions", "type": "grouped", "groupBy": "transition" },
    { "title": "Sent back to intake", "type": "grouped", "groupBy": "to", "rows": ["intake"] }
  ]
}
```

The history comes from each object's audit trail. Every change of the field from one value to another is one transition, with the status it left (`from`), the status it went to (`to`) and the time spent in `from`.

- `groupBy` is `status` (the status that was left, the same as `from`), `from`, `to`, or `transition` (`from → to` as one key). A `total` section gives one row over all transitions.
- `metric` is `count` (the default), or `avg`, `sum`, `min`, `max`, `median` or `p90` of the time spent, in `durationUnit`: `seconds`, `minutes`, `hours`, `days` (the default) or `weeks`.
- The value an object is created with starts the clock and is not a transition. The status an object is in now has not ended, so it adds no time.
- The period and the filters narrow the objects as for any section, on the section's date field. The field must be readable by the person rendering the report, and only objects they can read are counted.

`median` and `p90` interpolate between the two nearest visits, as the spreadsheet PERCENTILE.INC rule does: the median of 1, 2, 3 and 4 days is 2.5 days.

`rework: true` keeps only rework: moves into a status the object was in before. Grouped by `to`, it counts per status how often a case came back into it.

A status history section of type `series` or `metric`, with another `groupBy`, with a `columnBy`, or with an unknown metric or unit is refused before anything is read.
