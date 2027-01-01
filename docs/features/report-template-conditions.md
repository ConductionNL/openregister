# Conditions, labels and lists in report templates

A report template section can count only the objects that meet a condition, give every
object a label, or list objects as rows. Use it for figures such as "overdue" or
"finished on time", where the test compares two fields of one object, or a field with
the day the report is made.

## An example

```json
{
  "name": "Open work",
  "dataSource": { "register": "work", "schema": "task" },
  "sections": [
    {
      "type": "metric",
      "title": "Overdue",
      "condition": "doneAt IS NULL AND deadline < TODAY"
    },
    {
      "type": "grouped",
      "title": "Finished on time, per category",
      "groupBy": "category",
      "condition": "doneAt <= deadline"
    }
  ]
}
```

The first section counts the open tasks whose deadline has passed. The second counts,
per category, the tasks that were finished on or before their deadline.

## What a condition can say

| You write | Meaning |
| --- | --- |
| `<`, `<=`, `>`, `>=`, `=`, `!=` (or `<>`) | Compare a field with another field, a number, quoted text (`'open'`) or `TODAY` |
| `field IS NULL`, `field IS NOT NULL` | The field is empty, or filled |
| `AND`, `OR`, `( ... )` | Combine tests; `AND` binds tighter than `OR` |
| `@self.created`, `@self.owner`, ... | The object's own metadata |

- `TODAY` is the day the report is made. It is read once per report, so every section
  uses the same day. A comparison with `TODAY` compares calendar days, not times.
- Two dates compare as moments. Two numbers compare as numbers. Anything else compares
  as text. A date compared with text that is not a date never matches.
- A comparison with an empty field is false. Only `IS NULL` matches an empty field, so
  `doneAt <= deadline` skips tasks without a deadline.
- Keywords may be written in any case.

## Give every object a label

A `classify` section holds rules in order. Each object counts under the first rule it
meets, or under `otherwise`, so the counts add up to the number of objects. With
`groupBy` the table shows, per group, a count and a percentage for every label.

```json
{
  "type": "classify",
  "title": "Publication on time",
  "groupBy": "category",
  "rules": [
    { "label": "no deadline", "condition": "deadline IS NULL" },
    { "label": "on time", "condition": "doneAt <= deadline" },
    { "label": "late", "condition": "doneAt > deadline" },
    { "label": "overdue", "condition": "doneAt IS NULL AND deadline < TODAY" }
  ],
  "otherwise": "not done"
}
```

## List objects as rows

A `rows` section lists the objects as a table. A column is a field name, a field with a
title, or a set of rules whose label fills the cell. `sort` names a field and a
direction (`asc` or `desc`); empty values go last. `limit` cuts the list (1000 when not
given, at most 50,000). A cut list ends with a row such as "Showing the first 1000 of
1250 objects (limit 1000)", in every format.

```json
{
  "type": "rows",
  "title": "Documents",
  "columns": [
    "title",
    { "field": "category", "title": "Category" },
    "deadline",
    "doneAt",
    {
      "title": "Status",
      "rules": [{ "label": "on time", "condition": "doneAt <= deadline" }],
      "otherwise": "other"
    }
  ],
  "sort": { "field": "deadline", "direction": "asc" },
  "limit": 500
}
```

Both sections render in html, pdf, csv, xlsx and ods as a table with named columns.

## Rights

A section with a condition, a `classify` section and a `rows` section read the objects themselves, with the rights of the person
who makes the report. Objects that person may not read are not counted. A condition
reads at most 50,000 objects; narrow the period or the filter when a source holds more.

Specification: `openspec/changes/report-conditions-classify-rows`.
