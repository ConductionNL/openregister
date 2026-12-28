# A grouped report section can sum the counts that nested items carry

## Why

Some records are already aggregated: a daily roll-up holds a list of pages, each with its view count, and a map of devices to counts. Grouping on an array property (#17170) unnests scalar values and counts objects, so it cannot add up a count that each nested item carries. A report over such roll-ups needs app code today (found while moving portaliq's traffic report onto the engine, ConductionNL/portaliq#5214).

## What changes

- A grouped section can name `items`: a property that holds a list of objects. Every item of every object in the section is one input row; `groupBy` names a field of the item and `field` the number to sum.
- A grouped section can name `entries`: a property that holds a map of counts. Every key of the map is a group and its number is summed over the section's objects.
- Both read the objects with the caller's rights, like the other grouped sections. An item or entry whose number is missing or not a number adds nothing.
- The top-N options (`orderBy`, `direction`, `limit` and the `other` row, #17182) apply to the summed rows.
- Every writer (csv, xlsx, ods, html, pdf and json) renders these rows as it renders any grouped section, because the change is in the rows, not in the writers.

## Out of scope

Other metrics than `sum` over items or entries; nesting deeper than one level.

## Impact

- The grouped-section reading under `lib/Search/Service/Reporting/`.
- The template documentation gets an example.
- Story: ConductionNL/openregister#17795.
