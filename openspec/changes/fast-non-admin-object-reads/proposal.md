# Object reads for a non-admin answer quickly on an instance with many schema tables

## Why
On an instance with about 1,300 to 1,900 magic tables, object lists for an ordinary user hung for
45 to 70 seconds and then returned 500, and enough of them at once made the instance stop
answering (measured on 28 Dec 2026). One step on that path, the hierarchy check of
`HierarchyTableReader`, read the columns of every magic table from information_schema on the
first check of each request: 3.7 s locally with 1,881 tables.

## What changes
- `HierarchyDescender` primes `HierarchyTableReader` once per request with the parent columns of
  every hierarchical schema: one catalogue query that returns only the rows of those columns, not
  every column of every magic table, and not one query per (register, schema) pair. A column that
  was not primed is read from its own table. A failed catalogue read is logged once and not retried
  for the rest of the request.
- Measured on Postgres 16 with 1,800 magic tables (`tests/performance/hierarchy-catalogue-read.sh`):
  every column of every magic table 65 to 320 ms (63,000 rows); one table 4 to 10 ms, which
  becomes about 6 s for 1,500 (register, schema) pairs; the primed read 40 to 50 ms, one row per
  table.
- Further steps of the non-admin object list path are measured on the reference stack and fixed
  where they are slow (see tasks).

## Impact
`HierarchyTableReader`. No stored data changes.
