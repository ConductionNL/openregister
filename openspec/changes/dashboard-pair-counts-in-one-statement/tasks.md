# Tasks

## 1. Server

- [x] 1.1 `MagicSearchHandler::countQueryBuilder()` (the count query of `searchTable()`, built not run) and `UnionCounts` (count queries as one UNION ALL statement per 100, parameters renamed, a chunk that cannot be combined or run left out).
- [x] 1.2 `MagicMapper::countManyIn()`; `markListedTablesExist()` copies the walk's table list once per change.
- [x] 1.3 `MagicStatisticsHandler`: `setBatchCountCallback()`, `prefetchCounts()` before the totals walk and the chart walk; a pair left out is counted on its own.

## 2. Verification

- [x] 2.1 PHPUnit: `UnionCountsTest`, `MagicStatisticsHandlerBatchedCountsTest`, `MagicMapperStatisticsTableMemoTest` (copy once per change; a table without magic mapping counts 0 in a batch).
- [x] 2.2 Live on the sandbox reference stack with a fleet's registers: statements per answer, TTFB before and after, answers byte-identical, in the PR body.
