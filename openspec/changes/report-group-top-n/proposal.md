# Report engine: top-N in grouped sections

## Why
Lists such as the top subjects of a period or the most used publications are a grouped section ordered by its figure and cut after a few groups. Apps that build reports as templates (pipelinq, opencatalogi) need the engine to do that, so none of them writes its own sorting and cutting code.

## What changes
A grouped section takes four optional keys:

- `orderBy`: `value` (the section's figure) or `key` (the group's label).
- `direction`: `asc` or `desc`. Ordering by value defaults to descending, by key to ascending.
- `limit`: a whole number of 1 or more. The first `limit` groups are kept. A limit without `orderBy` orders by value, highest first.
- `other`: the label of the one row that holds the groups after the cut (default `other`), or `false` to leave them out.

Equal figures keep a stable order by key, so the cut is the same on every run. A group without a number sorts last in both directions. The rest row sums counts and sums, takes the smallest minimum and the largest maximum. Averages cannot be combined without their group sizes, so an averaging section has no rest row and refuses a named `other`.

Ordering applies after the listed `rows` are filled in, so a listed row with 0 can fall below the cut. Every writer (csv, xlsx, ods, html, pdf) renders the rest row like any other group, because they read only a group's key and figure.

## Out of scope
Series, total and metric sections: they have no groups to order.

Story: ConductionNL/openregister#17182
