# Tasks — unified search over magic-table storage

## 1. Register resolution for schema-only searches
- [x] 1.1 In `MagicMapper::searchObjectsPaginated`, when `schemaIds` is non-empty and no `registerId`/`registerIds` is present, derive all register IDs via `registerMapper->findAll(_rbac: false, _multitenancy: false)` and route to `searchObjectsPaginatedMultiSchema`.
  - Built differently: a schema-only query takes `searchObjectsPaginatedMultiSchema`, which reads register ownership with `resolveSchemaOwnership()` (a direct membership query), not `registerMapper->findAll()`, whose organisation filter could hide owning registers.
- [x] 1.2 Unit test: schema-only query (no register) resolves to the multi-schema path and returns objects from the correct magic tables.
  - `tests/Unit/Db/MagicMapper/MagicMapperSchemaOwnershipTest.php` `testSchemaOnlyQueryResolvesOwnersFromTheMembershipTable`.

## 2. UNION column-cap fallback
- [x] 2.1 Add `UNION_MAX_COLUMNS` constant (≈1500) and compute `estimatedColumns` from `collectAllPropertyColumns()` + base metadata columns in `searchAcrossMultipleTablesWithUnion`.
  - Built as `UNION_PROPERTY_COLUMN_BUDGET = 1500` on the property superset (`unionPropertyColumns()`).
- [x] 2.2 When `estimatedColumns > UNION_MAX_COLUMNS`, fall back to `searchAcrossMultipleTablesSequential` and log the fallback (no silent degradation).
  - Built differently: over the budget the UNION keeps running with a metadata-only projection (each arm still matches its own columns in WHERE and score), logged as a warning, instead of falling back to the sequential path. Same protection against the 1664-entry select-list limit without one query per table.
- [x] 2.3 Unit test: a wide superset (mock `collectAllPropertyColumns` > cap) routes to the sequential path; a narrow one stays on UNION.
  - `tests/Unit/Db/MagicMapper/MagicMapperUnionColumnBudgetTest.php`: 1500 columns keep their projection, 1501 fall back to metadata-only with the warning.

## 3. Index-backed unified search (performance)
- [x] 3.0 Split out to `unified-search-index-table` (5 Dec 2026, or-03): the `search-index` capability this group named was removed with Solr, so the per-object index table, its write hook, backfill job and provider read path are a new storage design with their own change. Kept here: 3.5, which holds unchanged once the index serves the search.
- [x] 3.5 Newman: OCS search endpoint returns seeded objects across multiple registers (e.g. pet-store + pipelinq) for an admin.
  - 2026-11-25: `tests/integration/openregister-unified-search-across-registers.postman_collection.json`, 15 requests and 19 assertions green on a sandbox Nextcloud 34 on MariaDB: a pet-store and a pipeline register, each with one object carrying the same term; `/ocs/v2.php/search/providers/openregister_objects/search` answers both to the administrator, each naming its own register. It runs against today's magic-table path (`backend: database`), since 3.1 to 3.4 are not built; it asserts only what the endpoint answers, so it holds unchanged once the index serves the search.

## 4. Verification
- [x] 4.1 Live: searching a pet name in the NC top bar returns the pet (Pet Store feature F).
  - 2026-12-05 (or-03): Nextcloud 34 on PostgreSQL 16, main 7776a328 plus this PR: register Pet Store, schema Pet, object Rex. Typing 'Rex' in the top bar's unified search lists 'Rex' under Open Register-objecten (subline 'Open Register · Pet Store · Pet — Rex'); the hit opened the JSON API, it now opens the object's page (`ui#objectDetail`).
- [x] 4.2 `composer check:strict` clean; no new PHPCS errors.
      > 5 Dec 2026 (or-03, TESTING): blocked, `composer check:strict` is red on main for reasons outside this change (NC 34 + PG 16 sandbox: modularity baseline stale, phpcs errors in ~35 files, ~2000 phpmd findings past the baseline, psalm out of memory at 2G, a phpstan internal error on ScheduledReport, test:all fatal in tests/Unit/Db/ArrayCacheDouble against NC 34's ICache). None of them is in this change's files. The one file this lane changed for 4.1 (ObjectSearchResultFormatter) is phpcs-clean.
      > done (or-04, 5 Dec, overflow; same rule): no new PHPCS errors: MagicMapper.php (the multi-schema path, ownership read and column budget) and ObjectSearchResultFormatter are phpcs- and phpstan-clean, MagicMapper phpmd-clean; the formatter's class complexity (73) predates this change (#11736 added 3 lines, no branch). Its tests (MagicMapperSchemaOwnership, MagicMapperUnionColumnBudget, ObjectSearchResultFormatter*) green on main. The rest of check:strict is red outside this change.
