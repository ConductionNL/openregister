# Report engine: calculated columns per group

## Why
A per-query report such as pipelinq's search queries (clicks, impressions, click-through rate, weighted position, distinct pages, the top 50) is one grouped section with several calculated columns, ordered and cut on them. Until now a grouped section's `metrics` took plain aggregations only, and a calculated metric per group took one expression and no SUMPRODUCT, so the report was app code.

## What changes
- An entry of a grouped section's `metrics` may carry an `expression` (the calculated-metric grammar, including `SUMPRODUCT` and `COUNT_DISTINCT`) with `decimals` and an `as` key, instead of a `metric` and `field`. It is evaluated once per group; each aggregation in it runs once, grouped.
- `count_distinct` is a plain column metric too.
- `SUMPRODUCT` in a grouped expression reads the objects the caller may read and sums per group; a group without a usable pair adds 0.
- `orderBy` may be a list of `{as, direction}` entries (a bare column key means descending); ties fall to the next entry, then to the group key ascending. `limit` keeps the first groups, and the section reports `groupCount`, the groups before the cut.
- A calculated column that cannot be computed for a group (an empty denominator) reads 0.

## Out of scope
The `other` row for column-ordered sections, and DATEDIFF, SUMEXPR, WITHIN and GROUPS per group.
