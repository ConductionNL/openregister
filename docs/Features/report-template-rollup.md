# Report sections that roll up along a tree

A `grouped` section can add up its amounts along a parent relation: accounts under account groups, tasks under task fields, organisation units under their parents. Every level of the tree gets a subtotal, a branch can carry its own sign, and the section can stop at a given depth.

```json
{
  "key": "balance",
  "title": "Balance",
  "type": "grouped",
  "groupBy": "account",
  "metric": "sum",
  "field": "amount",
  "rollUp": {
    "schema": "account",
    "key": "code",
    "parent": "parent",
    "label": "name",
    "depth": 2,
    "signs": { "2": -1 },
    "filters": { "active": true }
  }
}
```

The section first sums `amount` per `account`, as any grouped section does. `rollUp` then reads the tree's nodes and places each sum on the node whose `key` it carries.

| Option | Meaning |
| --- | --- |
| `key` | The node property that holds the key the amounts are grouped on. Required. |
| `parent` | The node property that holds the parent's key. Default `parent`. A relation object counts by its `id` or `uuid`. |
| `totalLabel` | The caption of the total row. Default: "Total", translated. |
| `label` | The node property shown as the row's caption. Default: the key. |
| `register`, `schema` | Where the nodes live. Default: the section's own. |
| `filters` | Narrow the nodes read, in the object-collection filter vocabulary. A `{"$param": "<name>"}` value takes the template's parameter, as a section filter does. |
| `sign` | `1` (default) or `-1`: the sign every node starts with, so a whole section can read debit positive. A node in `signs` still wins for itself and everything below it. Any other value is refused before anything is read. |
| `signs` | A node key mapped to `1` or `-1`. The sign applies to that node and every node below it, unless a deeper node sets its own. |
| `depth` | The number of levels shown. An amount below that level is counted in its ancestor at the last level shown. |

## What a roll-up section returns

The groups come in tree order, depth first. Siblings are listed in natural key order, so account 2 comes before account 10. Each row has `key`, `label`, `level` (1 for a root) and `value`: its own signed amount plus the values of its children. The last row is the total, at level 0, the sum of every signed amount.

```json
"groups": [
  { "key": "1", "label": "Assets", "level": 1, "value": 875.5 },
  { "key": "10", "label": "Fixed assets", "level": 2, "value": 750 },
  { "key": "2", "label": "Liabilities", "level": 1, "value": -300 },
  { "key": "Total", "label": "Total", "level": 0, "value": 575.5 }
]
```

An amount on a key the tree does not hold is shown as a root of its own, so nothing is lost. A node whose parent is missing, or whose parents form a cycle, is shown as a root too.

The html and pdf writers indent each level and print the total in bold. The csv, xlsx and ods writers indent the caption by two spaces a level. The json writer passes `level` and `label` on as they are.

## Rights

The amounts and the nodes are each read with the caller's rights. A node or an amount the caller may not read is not counted, and a caller who may not read the tree's schema gets the same refusal as for any other section.

## Refused templates

A template is refused before anything is read when `rollUp` is not an object, names no `key`, or sits on a section that also has `columnBy` or `minGroupSize` (a subtotal would add a hidden small group back up).

## Captions

Every row has a caption. A node without a `label` value is captioned with its key. Amounts booked on objects without a value for the section's `groupBy` form a root captioned "(no value)", translated. A `parent`, `label` or `totalLabel` that is not a string is refused before anything is read, and the error names the option.
