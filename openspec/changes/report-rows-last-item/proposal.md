## Why

A report template can list objects as rows, but a column cannot show the latest entry of a list inside the object, such as the last decision in a decision log or the last status change. The `items` option gives one row per entry, which lists the whole history instead. Reports that show "the latest decision" next to the object's own fields still need app code (found while moving opencatalogi's retention report onto the engine, opencatalogi#3935). Story: ConductionNL/openregister#21927.

## What changes

- A `rows` column takes a `last` option: `{field, last, otherwise, title}` shows the `last` field of the final entry of the list in `field`.
- When the list is missing, empty or not a list, or its final entry is not a record, the column shows `otherwise`, or an empty cell when the column names none.
- A `last` that is not a field name, or an `otherwise` that is not a single value, is refused before anything is read.
- The read guard is asked for the list field, as for any field column. The writers need no change: the section still comes back as `{columns, rows}` under `table`.

## Impact

`ReportRowList` reads the option per column and `ReportLastItem` picks the value. Nothing in the engine names an app or a domain.
