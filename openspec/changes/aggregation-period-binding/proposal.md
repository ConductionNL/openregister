# Proposal: aggregation-period-binding

## Why

A dashboard that shows period-to-date figures or a custom date range has to store one named aggregation per window, because a declared filter cannot take a date the caller picks. `ConductionNL/openregister#17328` asks for the same idea report templates already have (`{"$param": ...}`), for the named aggregations dashboards call directly.

## What changes

- A declared filter may hold `@period.from` and `@period.to` as values.
- `GET /api/objects/aggregations/{register}/{schema}/{name}` reads `period[from]` and `period[to]`, ISO-8601 dates or date-times, and the runner binds them into the filter before the query is built (the SQL fast path is unchanged).
- A bound that is not ISO-8601, or a declared placeholder with no bound, is answered `400` naming `period.from` or `period.to`; the filter is never widened or dropped.
- The cache key already holds the bound filter, so two windows never share an entry.

Out of scope: the per-row interval-overlap reducer, and `@period.*` inside a cross-schema `from` aggregation or a join filter.

## Impact

Aggregations that declare no `@period.*` placeholder behave as before.
