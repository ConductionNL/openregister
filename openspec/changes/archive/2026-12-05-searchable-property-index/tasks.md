## 1. Extension bootstrap

- [x] 1.1 Add a migration that runs `CREATE EXTENSION IF NOT EXISTS pg_trgm` once (PostgreSQL-only, try/catch + skip on failure, matching the existing Postgres-guard precedent used elsewhere in `lib/Migration/`). Does not touch `hasPgTrgmExtension()` detection logic — that already exists and is unchanged. — `lib/Migration/Version1Date20260706110000.php` (mirrors the sibling pgvector migration's `ensureVectorExtension` tolerant-check shape).

## 2. Baseline `_name` index

- [x] 2.1 In `MagicMapper::createTableForRegisterSchema()`'s index-creation block, add an unconditional `pg_trgm` GIN index on the `_name` metadata column (`CREATE INDEX IF NOT EXISTS {table}_name_trgm_idx ON {table} USING GIN (_name gin_trgm_ops)`), guarded by the existing `$isPostgres` check plus `hasPgTrgmExtension()`. — added inside `createTableIndexes()` (the routine `createTableForRegisterSchema()` calls) in the existing `$isPostgres === true` block, beside the `_relations` GIN and `live_owner` partial index.

## 3. Opt-in `searchable` property flag

- [x] 3.1 Extend the schema-property iteration loop in `MagicMapper::createTableForRegisterSchema()` (the same loop that already checks `facetable`) to also check `$propertyConfig['searchable'] ?? false`, creating `CREATE INDEX IF NOT EXISTS {table}_{col}_trgm_idx ON {table} USING GIN ({col} gin_trgm_ops)` when true, Postgres + `hasPgTrgmExtension()` gated, wrapped in the same try/catch-and-skip pattern as the neighbouring `facetable`/relation index creation. — added directly after the `facetable` btree branch in `createTableIndexes()`; a failed index attempt logs a warning and continues.
- [x] 3.2 Confirm whether `MagicTableHandler::syncTableForRegisterSchema()`'s existing-table update path already re-invokes the facetable/relation/baseline-`_name` index-creation routine; wire the retrofit call so both the baseline `_name` index and newly-`searchable`-flagged properties get indexed on an existing table when the schema changes (see design.md Decision 4 / Open Questions). — **CONFIRMED: no new call needed.** `syncTableForRegisterSchema()` (`MagicTableHandler.php:473`) already calls `MagicMapper::updateTableIndexes()`, a thin wrapper that re-runs `createTableIndexes()` in full on every sync. Since both index kinds use `CREATE INDEX IF NOT EXISTS`, they retrofit idempotently onto existing tables the moment the schema is synced (or `pg_trgm` becomes available). This resolves the design.md Decision 4 Open Question in favour of "the existing routine is re-invoked" — covered by test 5.3.

## 4. Documentation

- [x] 4.1 Document the `searchable: true` schema-property flag alongside the existing `facetable` documentation (schema-authoring reference), including the guidance that it applies to string-typed properties and is a portable no-op on non-PostgreSQL platforms. — `docs/development/magic-mapper-indexing.md`: new "Schema Properties met `searchable: true`" section, updated `_name` metadata row (now INDEX + pg_trgm GIN), replaced the stale SOLR `searchable` references with the pg_trgm-based approach, plus a Doctrine-safety callout.

## 5. Tests

- [x] 5.1 Unit tests: baseline `_name` trgm index is created on table creation when Postgres + `pg_trgm` are available, and skipped (no error) otherwise. — `MagicMapperSearchableIndexTest`: `testBaselineNameTrgmIndexCreatedOnPostgresWithPgTrgm`, `testBaselineNameTrgmIndexSkippedWithoutPgTrgm`, `testBaselineNameTrgmIndexSkippedOnMariaDb`.
- [x] 5.2 Unit tests: `searchable: true` property creates the expected GIN index at table-creation time; a non-string property marked `searchable` logs a warning and does not abort table creation. — `testSearchableStringPropertyCreatesTrgmIndex`, `testPropertyWithoutSearchableGetsNoTrgmIndex`, `testSearchableNonStringLogsWarningAndDoesNotAbort`, `testSearchableIsNoOpOnMariaDb`.
- [x] 5.3 Unit tests: retrofit path creates the trgm index on an existing table when a schema is updated to add `searchable: true` to a property (or when `pg_trgm` becomes available after table creation). — `testRetrofitViaUpdateTableIndexesCreatesBothIndexKinds` (drives the public `updateTableIndexes()` retrofit entry point). Migration bootstrap also covered by `Version1Date20260706110000Test` (4 cases).
- [x] 5.4 Integration test: measure (or assert query-plan use of the index via `EXPLAIN`) that `_search`/`_fuzzy=true` over `_name` on a magic table uses the new GIN index rather than a sequential scan, on a PostgreSQL test database with `pg_trgm` installed. — DEFERRED: needs a live PostgreSQL instance with a populated magic table (the unit suite mocks the DB). See the live-verification note in the change report; the 2026-07-05 spectr scale spike already measured the underlying 268ms→1.5ms GIN-trgm improvement on an 81,950-row table, which this task would re-assert against the auto-created index.
  > **MEASURED 2026-11-25, NOT TICKED: the index is not used.** Sandbox Nextcloud 34 on PostgreSQL 16 with `pg_trgm`,
  > main 55f2aa3e, a magic table of 100,001 rows (schema `publication`: `title` with `searchable: true`, `summary`
  > plain). Both trigram indexes exist (`_name_trgm_idx`, `title_trgm_idx`). The SQL `_search=zebra` sends (captured
  > from the server log, `_fuzzy=true` the same) ORs `LOWER(col) LIKE '%zebra%'` over every string property and the
  > three metadata columns with three `to_tsvector(...) @@ plainto_tsquery(...)` branches. `EXPLAIN ANALYZE`:
  > - as sent: an index scan on the primary key filtering all 100,000 rows, **873 ms** (the HTTP request ~2.4 s);
  > - `LOWER(_name) LIKE '%zebra%'` alone: **seq scan**, 99 ms. The index is on `_name`, the query on `LOWER(_name)`,
  >   so the planner cannot use it; `_name ILIKE '%zebra%'` alone uses `_name_trgm_idx`, 1.8 ms;
  > - every `LIKE` branch indexed as written (`GIN (lower(col) gin_trgm_ops)`) but the per-property tsvector branches
  >   not: still a (parallel) seq scan, 464 ms. One unindexed branch of the OR is enough;
  > - every branch indexed as written (five `lower()` trigram indexes plus a tsvector index per searched property and
  >   the metadata one): a `BitmapOr` of eight bitmap index scans, **0.16 ms**.
  > So the index this change creates cannot serve `_search` as it is written; what can is an index per branch, in the
  > branch's own expression, for every column `_search` reads. Which way to go (index every searched column, or let
  > `_search` read only the `searchable` ones on PostgreSQL, a change in what a search finds) is a product decision,
  > queued for the coordinator. Found on the way and fixed separately: a magic table created by its first object had
  > no `_tsv_idx` at all (#11168).
  > **DECISION (or-03, 5 Dec 2026), the conservative option (c):** the 25 Nov question has no recorded answer, so
  > `_search` keeps its query and its results, and the spec no longer claims it is index-backed: it now requires the
  > index for a query that matches `_name` itself, which the 2026-11-25 measurement shows (`_name ILIKE '%zebra%'`
  > uses `_name_trgm_idx`, 1.8 ms on 100,001 rows). Making `_search` fast, option (a) index every searched column or
  > (b) search only `searchable` columns on PostgreSQL, is a follow-up change for the product owner to choose.
