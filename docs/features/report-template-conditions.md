# Conditions in report templates

A report template section can count only the objects that meet a condition. Use it
for figures such as "overdue" or "finished on time", where the test compares two
fields of one object, or a field with the day the report is made.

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

## Rights

A section with a condition reads the objects themselves, with the rights of the person
who makes the report. Objects that person may not read are not counted. A condition
reads at most 50,000 objects; narrow the period or the filter when a source holds more.

Specification: `openspec/changes/report-conditions-classify-rows`.
