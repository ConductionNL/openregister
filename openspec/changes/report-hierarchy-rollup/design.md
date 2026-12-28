# Design: roll-up along a parent relation

## Configuration

```json
{
  "key": "balance",
  "type": "grouped",
  "groupBy": "account",
  "metric": "sum",
  "field": "amount",
  "rollUp": {
    "register": "finance",
    "schema": "account",
    "key": "code",
    "parent": "parent",
    "label": "name",
    "depth": 2,
    "signs": { "2": -1 }
  }
}
```

`register` and `schema` name where the tree's nodes live; they default to the section's own. `key`, `parent` and `label` are the node properties; `label` is optional.

## Engine

`ReportRollUp` is a pure function over the node list and the booked amounts by key. It builds the parent index, places unknown keys and broken parents as roots, walks the tree depth-first in node order, and returns the rows `{key, label, level, value}` plus a closing total `{key: 'Total', level: 0, value}`. A node's value is its own signed amount plus its children's values. The sign of a node is that of its nearest ancestor-or-self in `signs`, else `1`. With `depth`, nodes deeper than `depth` are not emitted but their value is part of their shown ancestor's value.

`ReportSectionQuery` reads the amounts as for any grouped section. `ReportTemplateGenerator` then hands the section to `ReportGroupShaping`, which gives a section with `rollUp` to `ReportRollUpSection` (and any other section its vocabulary rows). `ReportRollUpSection` reads the nodes through the caller-scoped `ReportRowReader` and calls `ReportRollUp`. The hook sits behind the generator rather than in `ReportSectionQuery`, which is at its coupling bound, and shares one constructor slot with the vocabulary rows so the generator keeps six parameters. The generator also validates `rollUp` before anything is read. The html writer (and so pdf) indents rows by `level` and bolds the total; the spreadsheet writer (csv, xlsx, ods) indents the caption through `ReportRollUp::caption()`; the json writer passes the rows on unchanged.
