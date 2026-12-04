# Tasks

## 1. Server

- [x] 1.1 `EmptyTables::among()`: one unfiltered `COUNT(*)` per table through `UnionCounts`; only tables answering 0 are reported, a failed chunk reports none.
- [x] 1.2 `MagicStatisticsHandler::emptyPairs()` before the totals walk and the chart walk: empty tables count 0 without schema preload or filtered count; one probe per table inside a window; a failed probe changes nothing.
- [x] 1.3 `DashboardService::preloadRegisterSchemas()`: the schemas of every register in one query before the register entries and the orphaned walk.

## 2. Verification

- [x] 2.1 PHPUnit: `EmptyTablesTest`, `MagicStatisticsHandlerEmptyTablesTest`, `DashboardServiceSchemaPreloadTest`; `MagicStatisticsHandlerBatchedCountsTest` unchanged and green.
- [x] 2.2 Live on the sandbox reference stack with a fleet's registers: TTFB before and after, answers byte-identical, in the PR body.
