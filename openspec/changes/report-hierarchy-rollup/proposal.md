# A grouped report section may roll up along a parent relation

## Why

Balance sheets, cost overviews and department figures group amounts along a tree: accounts under account groups, tasks under task fields, organisation units under their parents. A report section today groups on one flat property, so every level of such a tree, its subtotals and its sign conventions (a credit branch shown negative) stay app code in shillinq, humaniq and learniq.

## What changes

- A `grouped` section MAY declare `rollUp`. Its groups are then the nodes of a tree read from another schema: each node has a key, an optional parent key and an optional label. The amounts the section aggregates by `groupBy` are booked on the nodes whose key they carry.
- Every node shows the sum of its own amount and its children's subtotals, at its `level` (1 for a root). The section ends with a total row that equals the sum of all booked amounts after signs.
- `rollUp.signs` maps a node key to `1` or `-1`. The sign applies to that node and every node below it, unless a deeper node declares its own. Subtotals and the total add the signed amounts.
- `rollUp.depth` limits the levels shown. A node below that level is not shown; its amount is counted in its ancestor at the last level shown.
- An amount booked on a key the tree does not hold is shown as a root of its own, so no amount is lost. A parent that is missing or that makes a cycle makes the node a root.
- Every writer renders the roll-up rows in tree order with their level, so a reader sees the indentation and the subtotals.

## Impact

Templates without `rollUp` render exactly as before. The tree and the amounts are each read with the caller's rights, so a node or an amount the caller may not read is not counted. The engine stays generic: the tree's schema, its key, parent and label fields and the signs are configuration.

Story: ConductionNL/openregister#17174, epic ConductionNL/.github#1208 (through ConductionNL/openregister#17162).
