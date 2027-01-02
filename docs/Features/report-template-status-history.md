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
- `metric` is `count` (the default), or `avg`, `sum`, `min`, `max`, `median` or `p90` of the time spent, in `durationUnit`, or `bottleneck` (below): `seconds`, `minutes`, `hours`, `days` (the default) or `weeks`.
- The value an object is created with starts the clock and is not a transition. The status an object is in now has not ended, so it adds no time.
- The period and the filters narrow the objects as for any section, on the section's date field. The field must be readable by the person rendering the report, and only objects they can read are counted.

`median` and `p90` interpolate between the two nearest visits, as the spreadsheet PERCENTILE.INC rule does: the median of 1, 2, 3 and 4 days is 2.5 days.

`bottleneck` scores where cases wait longest: the median time in hours times the number of visits. A status with a median of 2 days (48 hours) and three visits scores 144. The score is in hours whatever the `durationUnit`, and on a working clock (below) the hours are working hours. A grouped section that names no `orderBy` lists the highest score first.

`rework: true` keeps only rework: moves into a status the object was in before. Grouped by `to`, it counts per status how often a case came back into it.

## Working hours

Set `workingClock` next to `statusHistory` (on the `dataSource` or on one section) to measure time in working hours instead of calendar time:

```json
"workingClock": { "days": [1, 2, 3, 4, 5], "from": "09:00", "to": "17:00", "timezone": "Europe/Amsterdam" }
```

`days` are week days from 1 (Monday) to 7 (Sunday), by default Monday to Friday. `from` and `to` are `HH:MM` (by default 09:00 and 17:00) and `timezone` defaults to UTC. A visit from Friday 16:00 to Monday 10:00 then lasts 2 hours. Without `workingClock` durations stay calendar time. A clock that is not usable (no days, an end before the start, an unknown time zone) is refused before anything is read.

A status history section of type `series` or `metric`, with another `groupBy`, with a `columnBy`, or with an unknown metric or unit is refused before anything is read.
