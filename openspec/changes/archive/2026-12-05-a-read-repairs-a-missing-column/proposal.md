# A read repairs a missing column

## Why

Live on NC 34 + MariaDB (live-dossiq-1, 29 Nov 2026): on an instance where dossiq's `caseType`
schema had renamed a property (`catalog` to `catalogus`), the magic table still had the old
column, and every `GET /api/objects/dossiq/caseType?_search=...` answered 500
`Unknown column 't.catalogus' in 'WHERE'`. `_search` reads every string column the schema
declares, so one missing column breaks every list and count of that schema.

Reads do not sync the table on every request (for speed); the table is synced by the next
write or configuration import. Until then the schema's lists were down.

## What changes

- A search or count on a magic table that the database refuses with an invalid-field-name
  error (a column the schema declares is missing) syncs that table once
  (`syncTableForRegisterSchema`, which only adds and retypes columns) and runs the read again.
  The sync is logged as a warning naming the table.
- Any other failure, a failure of the sync, or a second failure is thrown as before. The
  normal path does no extra work.

## Impact

- New `lib/Db/MagicMapper/MagicColumnDriftRetry.php`; `MagicMapper::searchObjectsInRegisterSchemaTable()`
  and `runCountQuery()` (behind `countIn()` and `countOrFailIn()`) read through it.
