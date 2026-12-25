# Grouped report sections: two grouping fields and several metrics

## Why
Cross tables (cases per type and month) and per-group figures (count and average duration per channel) needed app code, because a grouped section had one grouping field and one metric. Engine extension E5 of the report inventory (story 17166).

## What changes
- A grouped section's `groupBy` may be a list of two fields: the first is the rows, the second the columns (a pivot). The table carries a row total, a column total and a grand total, each computed by the engine, so they hold for every metric (an average of averages is never shown).
- A grouped section may list `metrics` (count, sum, avg, min, max, each with `field`, `as`, `label`): one row per group, one column per metric, in the order configured. A pivot takes one metric.
- Both answer as the `{columns, rows}` table every writer already renders (csv, xlsx, ods, html, pdf), next to the section's `groups` for readers of those.
- A malformed grouping or metric list is refused before anything is read.

## Out of scope
More than two grouping fields; a pivot with several metrics; a json writer (E1).
