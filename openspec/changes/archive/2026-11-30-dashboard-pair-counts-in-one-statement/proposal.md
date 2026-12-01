# The dashboard counts its register/schema tables in a few statements

## What was wrong

The totals walk of `GET /api/dashboard` and the object charts of
`GET /api/dashboard/panels` count every register/schema table with its own
`COUNT(*)` statement. On a fleet install that is 573 tables, so 573 database
round trips per answer (~100-140 ms of each answer, against the 100 ms API rule).
Each count also copied the walk's whole table list (573 names) into the
mapper's existence memo, 573 x 573 iterations per answer.

## What changes

- `MagicSearchHandler::countQueryBuilder()` builds a table's count query
  (filters, RBAC, multi-tenancy, root scope) without running it. `searchTable()`
  runs exactly that query for `_count`.
- `UnionCounts` sends many count queries as
  `SELECT <i> AS pair_index, c<i>.* FROM (<count query>) c<i> UNION ALL ...`,
  100 per statement. Each query keeps its SQL and its parameters, which are
  renamed per query. A query with positional parameters, a failed statement or a
  missing row leaves its chunk out.
- `MagicMapper::countManyIn()` counts many tables that way. Like `countIn()`, it
  counts a table without a table and without magic mapping as 0. A table it
  cannot batch is left out of its answer.
- The totals and chart walks of `MagicStatisticsHandler` count their pairs with
  one `countManyIn()` call before walking, skipping pairs the window already
  holds. A pair left out is counted on its own as before, with the same failure
  handling.
- The walk's table list is copied into the existence memo once per change of the
  list, instead of once per count.
- Inside a window, a walk whose pairs are all counted already answers from the
  memo without reading its registers and schemas again. The dashboard walks the
  totals, then 35 registers and 529 schemas over the same pairs.

The answers are byte-identical.

## Out of scope

- The PHP cost of building each table's count query (RBAC, multi-tenancy filters).
