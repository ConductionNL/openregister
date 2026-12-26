# Tasks: aggregation-period-binding

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 Read `period[from]` and `period[to]` in `AggregationController` for named aggregations; an invalid or missing bound answers 400.
- [x] 1.3 Bind `@period.from` / `@period.to` in the declared filter before the query is built (`AggregationPeriod`).
- [x] 1.4 The bound period is part of the cache key (the key holds the bound filter).
- [x] 1.5 Unit tests for every scenario.
- [x] 1.6 Document the placeholders in `docs/technical/aggregation-api.md`.
