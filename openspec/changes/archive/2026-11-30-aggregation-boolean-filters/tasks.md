# Tasks: aggregation-boolean-filters

- [x] 1.1 `BooleanFilterValues::read()`: a boolean property's `true`/`false`/`1`/`0` (scalar, list item, operator operand; not `isnull`) read as a boolean.
- [x] 1.2 `AggregationRunner` applies it to the ad-hoc query (`resolveAdhocQuery`) and the named run filter (`resolveRunFilter`).
- [x] 1.3 Native bindings: a boolean binds as `1`/`0` outside Postgres (`bindValue` / `boolBinding`).
- [x] 1.4 PHP path: `scalarLooseEquals` compares a boolean side as a boolean.
- [x] 2.1 `nativeShapeSupported`: the ungrouped shape runs natively on MySQL and SQLite.
- [x] 3.1 Unit tests: `BooleanFilterValuesTest`; `AggregationRunnerMultiMetricTest` boolean cases on the native (SQLite) and PHP paths; `AggregationRunnerNativeSqlTest` MySQL/SQLite scalar and boolean binding cases; golden fixtures re-recorded for the cases that pinned the old PHP fallback.
- [x] 3.2 Measure a dossiq stat tile on the sandbox reference stack (MariaDB) before and after, and check every figure against the list endpoint.
