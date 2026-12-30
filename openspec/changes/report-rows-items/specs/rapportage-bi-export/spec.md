## ADDED Requirements

### Requirement: A rows section may list the items of a list inside each object

A report template MAY declare a `rows` section with `items` naming a list field. The section MUST then have one row per item of that list inside each object it reads, with the caller's rights, the items of one object together and in the list's order. A column MUST name a field of the item, or `{object, title}` a field of the object the item sits in. The `sort` and `limit` MUST apply to the items, and a cut list MUST end with a row naming the limit and the number of items. An object whose list is missing, empty or not a list MUST add no rows. A rules column with `items`, an `items` that is not a field name and an object column without `items` MUST be refused before anything is read. The section MUST come back as `{columns, rows}` under `table`, so every writer renders it unchanged.

#### Scenario: Items of a list inside one object
- GIVEN one object whose `fixedAssets` holds `[{"name": "Gemeentehuis", "bookValue": 1200000}, {"name": "Brug", "bookValue": 300000}]`
- WHEN a rows section names `items: "fixedAssets"` and the columns `name` and `bookValue`
- THEN the section has one row per item, in the list's order, with those two columns

#### Scenario: Several objects
- GIVEN two objects that each hold such a list
- WHEN the same section renders
- THEN the rows of both objects appear, each object's items together, and a column may name a field of the object itself (for example its `fiscalYear`)

#### Scenario: Sort, limit and writers
- GIVEN such a section with a sort and a limit
- WHEN it renders as html, pdf, csv, xlsx and ods
- THEN the sort and the cut apply to the items, and every writer shows the same rows
