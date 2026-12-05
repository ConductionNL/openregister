# Tasks

## 1. Server

- [x] 1.1 `EmptyTables::among()`: one unfiltered `COUNT(*)` per table through `UnionCounts`; only tables answering 0 are reported, a failed chunk reports none.
- [x] 1.2 `EmptyTables::ofPairs()` before the totals walk and the chart walk of `MagicStatisticsHandler`: empty tables count 0 without a filtered count; one probe per table inside a `rememberPairCounts()` window; a failed probe changes nothing.
- [x] 1.3 `EmptyTables::worthProbing()`: only tables the database catalogue estimates at no rows are probed (information_schema TABLE_ROWS, PostgreSQL reltuples); without an estimate every table is probed. The probe's exact count decides, never the estimate.

## 2. Verification

- [x] 2.1 PHPUnit: `EmptyTablesTest`, `MagicStatisticsHandlerEmptyTablesTest`; `MagicStatisticsHandlerBatchedCountsTest` unchanged and green.
- [x] 2.2 Live on the sandbox reference stack with a fleet's registers: TTFB before and after, answers byte-identical, in the PR body.
