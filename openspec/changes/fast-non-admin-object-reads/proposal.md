# Object reads for a non-admin answer quickly on an instance with many schema tables

## Why
On an instance with about 1,300 to 1,900 magic tables, object lists for an ordinary user hung for
45 to 70 seconds and then returned 500, and enough of them at once made the instance stop
answering (measured on 28 Dec 2026). One step on that path, the hierarchy check of
`HierarchyTableReader`, read the columns of every magic table from information_schema on the
first check of each request: 3.7 s locally with 1,881 tables.

## What changes
- `HierarchyTableReader` reads the columns of the one table it is asked about, not of every magic
  table. A failed catalogue read is logged once and not retried for the rest of the request.
- Further steps of the non-admin object list path are measured on the reference stack and fixed
  where they are slow (see tasks).

## Impact
`HierarchyTableReader`. No stored data changes.
