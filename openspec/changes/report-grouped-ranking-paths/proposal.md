# Report engine: top-N options on every grouped section path

## Why
`orderBy`, `direction`, `limit` and `other` (change `report-group-top-n`) are checked on every grouped section, but they were applied only to a plain grouped section counted by the aggregation runner. A status-history, `currentValue`, audit-trail, vocabulary or `sumexpr` section accepted the options and then ignored them, so a template author got every group back without being told why. A pivot (`columnBy`) or a section with a metric list (`metrics`) accepted them too, although such a section has no single figure per group to rank by.

## What changes
- A grouped status-history, `currentValue`, audit-trail and `sumexpr` section orders and cuts its groups as a plain grouped section does, after its listed `rows` are filled in. A `currentValue` and an audit-trail section always count, so their rest row sums whatever `metric` the section names.
- A section with a `vocabulary` is counted without the options and ordered and cut after its vocabulary rows are in. Otherwise a vocabulary value that fell into the rest row would come back as its own row with 0.
- A pivot or metric-list section that sets `orderBy`, `direction`, `limit` or a named `other` is refused before anything is read, with a message naming the option. `other: false` asks for nothing and passes.

## Out of scope
A `rollUp` section: its rows form a tree, and cutting a tree is its own question.

Story: ConductionNL/openregister#20979
