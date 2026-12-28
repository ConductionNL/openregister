# Summing the counts nested items carry

Some records are already aggregated. A daily traffic roll-up, for example, holds a list of pages with a view count each, and a map of devices to counts. A grouped section that groups on such a property counts objects, so it cannot add up the counts inside them. Name `items` or `entries` instead, and the section sums those numbers over every object in the period.

## A list of objects: `items`

```json
{
  "name": "Most viewed pages",
  "dataSource": { "register": "traffic", "schema": "daily-rollup" },
  "dateField": "day",
  "sections": [
    {
      "key": "pages",
      "type": "grouped",
      "title": "Views per page",
      "items": "pages",
      "groupBy": "path",
      "metric": "sum",
      "field": "count"
    }
  ]
}
```

`items` names the property that holds the list. Every item of every object is one input row: `groupBy` names the item's field to group on, and `field` the number that is summed. Over three roll-ups whose `pages` are `[{"path": "/a", "count": 4}, {"path": "/b", "count": 1}]`, `[{"path": "/a", "count": 6}]` and `[{"path": "/b", "count": 2}]`, the section has two rows: `/a` with 10 and `/b` with 3.

## A map of counts: `entries`

```json
{
  "key": "devices",
  "type": "grouped",
  "title": "Views per device",
  "entries": "devices",
  "metric": "sum"
}
```

`entries` names a property that holds a map such as `{"desktop": 12, "mobile": 7}`. Every key of the map is a row, and its numbers are summed over the objects. An `entries` section needs no `groupBy`.

## Rules

- The objects are read with the reader's rights, as every other section. A property the reader may not see refuses the report.
- An item or entry without a number, or with a value that is not a number, adds nothing. An item without the `groupBy` field adds nothing either.
- `metric` is `sum` (it may be left out). A section with another metric, with both `items` and `entries`, with a `columnBy`, with `currentValue`, with a `statusHistory` (its own or the template's `dataSource`'s), or of another type than `grouped` is refused before anything is read.
- `rows` works as on any grouped section: a listed key with no items appears with 0. The top-N options (`orderBy`, `direction`, `limit` and `other`) apply to the summed rows.
- Every format (CSV, XLSX, ODS, HTML, PDF and JSON) renders the rows as any grouped section.
- One section reads at most as many objects as a calculated SUMPRODUCT does; narrow the period or the filter when more match.
