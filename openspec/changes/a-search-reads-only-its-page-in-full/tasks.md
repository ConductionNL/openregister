# Tasks: a-search-reads-only-its-page-in-full

- [x] 1.1 `MagicMapper::tableColumnSet()`: a table's columns as a set, read once per arm instead of one existence call per superset column.
- [x] 1.2 `runUnionBatch(pageKeysOnly: true)` projects metadata, the order's property columns (`unionOrderColumns()`) and the score; `MagicUnionArm::$projectedColumns` keeps `existingColumns` over the whole superset.
- [x] 1.3 `unionPageInFull()` / `unionRowsById()` / `unionRowInFull()`: the page's rows re-read per table by id (`MagicUnionArm::$onlyIds`), rebuilt key-for-key; a row gone since the pick is left out; a batch over the column budget is not re-read.
- [x] 1.4 A many-batch search sums the window totals of each batch's first statement (`unionBatchTotal()`); one unknown batch total leaves the count to the caller.
- [x] 1.5 `primeTableExistenceForPairs()`: existence of every pair's table from one `information_schema.tables` read before the row probe; the column catalogue is read after it, for the tables that get an arm only.
- [x] 2.1 Unit tests in `MagicMapperUnionBatchGoldenTest` (narrow pick, re-read by id, row shape, gone row, column budget, summed total, unknown total, one re-read statement over two tables, existence in one read, columns of the kept tables only).
- [x] 2.2 Measure `GET /api/objects?_search=…` (plain, ordered, 100 rows, no hits) on the sandbox reference stack at fleet scale, before and after, and compare the answers.
