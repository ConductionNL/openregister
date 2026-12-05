# Tasks — unified search index table

## 0. Decide
- [x] 0.1 Measure the magic-table path (with `searchable-property-index`'s trigram indexes) on an install with many searchable schemas; build the table only if it is too slow.
  - measured (or-03, 5 Dec, Nextcloud 34.0.6 + PostgreSQL 16.14, php -S): one register, 300 searchable schemas, 200 objects each (60,000 objects), plus the 44 schemas a fresh install brings. Median of 5 per term, OCS floor (`/ocs/v2.php/cloud/capabilities`) 298 ms: `kl` 2898 ms, `klacht` 2988 ms, `vergunning` 3053 ms, `Z-200-1` 3109 ms, `zzzqqq` (no match) 3027 ms. Before the trigram rebuild the same terms took 2734-3013 ms: the trigram indexes change nothing.
  - where the time goes (PostgreSQL statement log, one search): about 313 `information_schema.columns` reads, one per searchable table (`MagicTableColumnReader`, no cross-request cache), about 1.0 s; seven UNION chunks of at most 50 tables (`SCHEMA_CHUNK_SIZE`), about 1.2 s; the rest about 0.3 s. The cost grows with the number of searchable tables, not with the rows that match, so no per-column index can fix it.
  - decision: too slow (about 2.7 s over the floor against the 100 ms API budget). Build the index table (group 1).

## 1. Index-backed unified search (moved from unified-search-magic-table-storage group 3)
- [x] 1.1 The index table row shape, with its migration.
  - DECISION (or-03, 5 Dec): the index narrows which schemas a search opens instead of answering the search itself, so RBAC, tenancy, published, ordering and paging stay in the magic-table path and cannot drift. The row is therefore object_uuid, register_id, schema_id, search_text, indexed_at (`Version1Date20261205140000`); title, excerpt, organisation, owner and published are not needed. Spec amended to match.
- [x] 1.2 Write-path hook: upsert/remove the index row on magic-table object save/delete (`SearchIndexListener` on ObjectCreated/Updated/Deleted; a failed write is logged, never fails the save).
- [x] 1.3 Backfill `BackgroundJob` to seed index rows for existing objects; chunked + resumable (`SearchIndexSyncJob`, cursor in app config; a table whose rows changed after its last sync is re-synced, which also catches writes that dispatch no event).
- [x] 1.4 `ObjectsProvider` asks the index (one query) which searchable schemas can hold a hit, behind `search_index_enabled` (off by default); falls back to every schema when the index is off, unsupported, incomplete for a schema, the term has operators or synonyms, or the query fails (`SearchIndexNarrowing`).
- [x] 1.5 PHPUnit: `ObjectsProviderTest` covers index hit, fallback path, and RBAC/tenant filtering (plus `SearchIndexNarrowingTest`, `SearchIndexTextTest`, `SearchIndexListenerTest`; 22 tests green).

## 2. Verification
- [x] 2.1 The Newman collection `openregister-unified-search-across-registers` stays green with the index on.
  - blocked (or-03, 5 Dec): needs a live NC 34 + PostgreSQL 16; this run's sandbox refused starting a local PostgreSQL. Also re-measure the 0.1 terms with the index on (60,000 objects, 300 schemas).
  - or-12, 5 Dec (Nextcloud 34 + PostgreSQL 16.16, php -S, main 6dc42447): with `search_index_enabled=true` the collection as written is 15 requests, 19 assertions, 0 failed (its new schemas are not synced yet, so that run takes the fallback). To exercise the narrowing itself the collection was also run split: setup, then `SearchIndexSyncJob` until the cursor is empty (both new schemas covered, one index row each), then the search, then teardown: 19 assertions, 0 failed. Twice, once without and once with `pg_trgm`.
  - re-measure, same rig as 0.1 (one register, 300 searchable schemas, 200 objects each, 60,000 objects plus the install's own schemas; 340 schemas covered, 60,057 index rows). Median of 5, ms, OCS floor 319-339:

    | term | index off | index on, no pg_trgm | index on, pg_trgm |
    | --- | --- | --- | --- |
    | `kl` | 2500 | 2402 | 2404 |
    | `klacht` | 2200 | 2416 | 2352 |
    | `vergunning` | 2426 | 2394 | 2211 |
    | `Z-200-1` | 2376 | 686 | 351 |
    | `zzzqqq` (no match) | 2391 | 651 | 352 |

  - what it shows: a term that only some schemas hold now costs about 12 ms over the floor (the index query reads the trigram index, then the magic-table path opens only the matching schemas). Without the `pg_trgm` extension the index query scans every row (314 ms at 60,000 rows), so the extension belongs on every PostgreSQL install that switches the index on. A term that every schema holds (`klacht`, `vergunning` and `kl` are in all 300 here) cannot be narrowed and stays at about 2 s over the floor: that cost is the per-table column read and the UNION chunks named in 0.1, outside this change (NOTE queued).
  - soft delete: a deleted object keeps its index row (the soft delete is an update and the row stays in its table, so the table count still matches). That only lets the search open one schema too many; the magic-table path still drops deleted objects.
- [x] 2.2 `composer check:strict` clean.
  - blocked (or-03, 5 Dec): check:strict is red on main for reasons outside this change; the changed files are phpcs, phpstan and psalm clean (#12081).
  - or-12, 5 Dec, on the nine lib files of #12081 at main 6dc42447: phpcs 0 errors (warnings only); phpstan no errors; psalm only `MissingOverrideAttribute` (9, the repository-wide convention: 161 of the listeners carry no `#[\Override]`; the full-project psalm run is green, or-x2 5 Dec); PHPUnit `SearchIndexListenerTest` 5, `ObjectsProviderTest` 48, `tests/Unit/Service/Search/SearchIndex` 9, all OK. The whole-repo `composer check:strict` on main exits 1 on debt outside this change (or-12 13:59Z run: phpcs in other files, phpstan 33 elsewhere, modularity), as in the archived changes of 5 Dec.
