# Grouped report sections: several metrics per group

## Why
Per-group figures (count and average duration per channel) needed app code, because a grouped section had one metric. Engine extension E5 of the report inventory (story 17166). The pivot half of that story is built in #17228 (`groupBy` plus `columnBy`), so this change keeps only the metrics list and the template format has one pivot form.

## What changes
- A grouped section may list `metrics` (count, sum, avg, min, max, each with `field`, `as`, `label`): one row per group, one column per metric, in the order configured.
- It answers as the `{columns, rows}` table every writer already renders (csv, xlsx, ods, html, pdf), next to the section's `groups` for readers of those.
- A malformed metric list is refused before anything is read.

## Out of scope
The pivot (see #17228); a json writer (E1).
