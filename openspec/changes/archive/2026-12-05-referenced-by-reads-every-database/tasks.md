# Tasks: referenced-by-reads-every-database

- [x] 1.1 `MagicTableHandler::fetchMagicTableRows()` lists the magic tables from `information_schema.tables` scoped by `CatalogueScope` (unit: `MagicTableDdlUnitsGoldenTest`, MySQL and PostgreSQL scope)
- [x] 1.2 `MagicSearchHandler::applyRelationsContainsFilter()` also matches a relation ending in `/<uuid>`, wildcards escaped, on both dialects (unit: `MagicSearchHandlerRelationsFilterMariaDbTest`, `MagicSearchHandlerRelationsContainsUriTest`)
- [x] 2.1 Live: dossiq case-objects-hinge reverse-view test green on NC 34 + MariaDB (live-dossiq lane, after merge)
      Blocked (or-02, 5 Dec): a dossiq e2e on MariaDB, the live-dossiq lane's run.
      Done (or-05, 5 Dec, overflow): Nextcloud 34.0.6 on MariaDB 11.8.10 (docker, `utf8mb4_uca1400_ai_ci`), OpenRegister main e2ba0db9, dossiq development 17ede123. `npx playwright test tests/e2e/case-objects-hinge.spec.ts --retries 0` in dossiq: 5 passed, including "names the case in the reverse view on the object, from the first save" (`/referenced-by` lists the case by name) and the declared list surface. The first run on the cold instance had one 403 on the very first case create (test 1), passing on retry; the second run, no retries, was clean.
