## Why

A report template can list the objects of a schema as rows, but not the items of a list inside each object. The BBV annual statements keep their `paragraphs` and `fixedAssets` as arrays inside one object, so a document that shows them needs app code today.

## What changes

- A `rows` section takes an `items` option naming a list field. The section then has one row per item of that list inside each object read, the items of one object together and in the list's order.
- A column names a field of the item. `{object, title}` names a field of the object the item sits in, for example its `fiscalYear`.
- The sort and the limit apply to the items. A cut list ends with a row naming the limit and the number of items.
- Rules columns are refused with `items`, and an object column is refused without it, before anything is read.
- The writers need no change: the section still comes back as `{columns, rows}` under `table`.

## Impact

`ReportRowList` reads the option and `ReportRowItems` expands the objects. Only the list field and the object columns are read from the objects, so the read guard keeps checking real properties.
