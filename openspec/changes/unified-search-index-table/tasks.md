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
- [ ] 2.1 The Newman collection `openregister-unified-search-across-registers` stays green with the index on.
  - blocked (or-03, 5 Dec): needs a live NC 34 + PostgreSQL 16; this run's sandbox refused starting a local PostgreSQL. Also re-measure the 0.1 terms with the index on (60,000 objects, 300 schemas).
- [ ] 2.2 `composer check:strict` clean.
  - blocked (or-03, 5 Dec): check:strict is red on main for reasons outside this change; the changed files are phpcs, phpstan and psalm clean (#12081).
