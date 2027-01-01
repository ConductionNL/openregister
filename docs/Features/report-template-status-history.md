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
- `metric` is `count` (the default), or `avg`, `sum`, `min` or `max` of the time spent, in `durationUnit`: `seconds`, `minutes`, `hours`, `days` (the default) or `weeks`.
- The value an object is created with starts the clock and is not a transition. The status an object is in now has not ended, so it adds no time unless you ask for it (below).
- The period and the filters narrow the objects as for any section, on the section's date field. The field must be readable by the person rendering the report, and only objects they can read are counted.

A status history section of type `series` or `metric`, with another `groupBy`, with a `columnBy`, or with an unknown metric or unit is refused before anything is read.

## Counting the current status

Give `statusHistory` as a map to also count the status an object is in now:

```json
"dataSource": {
  "register": "zaken", "schema": "klachten",
  "statusHistory": { "field": "status", "includeCurrent": true, "endField": "endDate" }
}
```

With `includeCurrent: true` the current status counts as one more transition, with an empty `to`. It runs from the last change of the field up to the object's end date when `endField` names a date field that holds one, so a closed case's last status stops where the case ended. An open case, or an object without an end date, runs up to the moment the report renders. Without `includeCurrent` only finished visits count.

A section that groups by `to` shows these current visits under an empty key, and one that groups by `transition` under `<status> → `, so filter or label that group in the template if it should not show.
