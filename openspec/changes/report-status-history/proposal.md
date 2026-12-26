# A report section may read the history of a status field

## Why

Throughput, rework and process reports ask how long objects stay in each status and how often they move from one status to another. A report section today counts the objects as they are now, so a status that was set and left again leaves no trace in a report, and every app that needs these figures (dossiq's process mining, among others) has to read the audit trail in its own code. Story: ConductionNL/openregister#17184, part of epic ConductionNL/.github#1208.

## What changes

- A template's `dataSource`, or one section, MAY name `statusHistory`: a field name, or `{field: <name>}`. The section then counts the transitions of that field, read from each object's audit trail, instead of the objects themselves.
- A transition is one change of the field from one value to another: `from`, `to`, and `duration`, the time between the change that set `from` and the change that left it. The value an object is created with starts the clock and is not a transition. The status an object is in now has not ended, so it adds no duration.
- A `grouped` status history section groups by `status` (the status that was left), `from`, `to` or `transition` (`from → to` as one key). A `total` section gives one row. `metric` is `count` (default) or `avg`, `sum`, `min`, `max` of the duration, in `durationUnit` (`seconds`, `minutes`, `hours`, `days` (default), `weeks`). `rows` keeps listed keys at 0 as for any grouped section.
- A status history section of another type, with another grouping, a second field (`columnBy`), or an unknown metric or unit is refused before anything is read.

## Impact

Templates without `statusHistory` render exactly as before. The objects are read with the caller's rights, the period narrows them on the section's date field as for any section, and the field must be readable by the caller; only that field's values are taken from the audit trail. Each object's history is read through the existing index on the audit trail's `object_uuid`, so no new index is needed. A section reads at most `ReportRowReader::ROW_CAP` objects, as DATEDIFF does.
