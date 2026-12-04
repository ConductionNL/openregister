# A dashboard table without rows counts 0 without its schema or filtered count

## What was wrong

The totals walk of `GET /api/dashboard` and the object charts of
`GET /api/dashboard/panels` build a filtered count query (RBAC, multi-tenancy,
drafts, archive, deleted lens) for every register/schema table and read every
table's schema to build it. On a fleet install (dossiq + pipelinq: 383 tables,
386 schemas) most tables hold no row at all (73 of 383 on a fresh install), yet
each still cost its schema hydration and ~50 us of query building: ~19 ms of
builders and ~12 ms of schema hydration per answer. `GET dashboard?_totals=1`
took 116-132 ms and `dashboard/panels` 105-130 ms against the 100 ms API rule.

## What changes

- `EmptyTables` counts the rows of a walk's tables with one plain `COUNT(*)` per
  table, sent together through `UnionCounts`, and reports the tables without rows.
- The totals walk and the chart walk of `MagicStatisticsHandler` probe their
  tables first (walks of two tables or more). A table without rows counts 0: its
  schema is not preloaded for the walk and no filtered count is built for it.
  Every other table is counted exactly as before. Inside a `rememberPairCounts()`
  window each table is probed once. A failed probe leaves every table to the
  counts of before.
- `DashboardService` loads the schemas of every register in one query before the
  register entries and the orphaned walk, which find them one by one and relied
  on the statistics walk having loaded them.

A filtered count only narrows its own table's rows, so an empty table counts 0
for every reader; only the zero answers of the probe are used, so no count is
revealed that the reader's filters would hide. The answers are byte-identical.

## Out of scope

- Answering the filtered counts of tables with rows faster (the 4 Dec QUESTION on
  an unfiltered fast path for readers without RBAC or tenancy filters).
