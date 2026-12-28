# Design: audit trail archive

## D-1 Same columns, same ids

The archive table copies the live table's columns. A moved row keeps its id, so the chain walk orders both tables by id and needs no mapping. A unique index on id keeps a batch that is retried from inserting a row twice.

## D-2 Copy, then delete, in one transaction

The job selects up to 500 rows with `created` before now minus `audit.archiveAfter` and an id below the live table's newest id. It inserts them into the archive and deletes them from the live table in one transaction. A failure rolls back both, so a row is never in neither table. Tombstoned rows move like any other; their tombstone ledger entries stay where they are and are found by row id.

## D-3 The walk crosses the boundary

`readChainWindow()` reads from the archive while the walk's `afterId` is below the archive's highest id, then from the live table. The first live row's `previous_hash` must equal the last archived row's `hash`; a mismatch is reported as a break at that id, like any other. The report gains `archiveBoundaryId`.

## D-4 Readers

`GET /api/audit-trails/archive` reuses the index filters and the administrator check of the administrative rows. Per-object trails keep reading the live table only; the archive is for audits and compliance, not the object page.
