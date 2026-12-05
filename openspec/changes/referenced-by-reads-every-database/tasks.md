# Tasks: referenced-by-reads-every-database

- [x] 1.1 `MagicTableHandler::fetchMagicTableRows()` lists the magic tables from `information_schema.tables` scoped by `CatalogueScope` (unit: `MagicTableDdlUnitsGoldenTest`, MySQL and PostgreSQL scope)
- [x] 1.2 `MagicSearchHandler::applyRelationsContainsFilter()` also matches a relation ending in `/<uuid>`, wildcards escaped, on both dialects (unit: `MagicSearchHandlerRelationsFilterMariaDbTest`, `MagicSearchHandlerRelationsContainsUriTest`)
- [ ] 2.1 Live: dossiq case-objects-hinge reverse-view test green on NC 34 + MariaDB (live-dossiq lane, after merge)
      Blocked (or-02, 5 Dec): a dossiq e2e on MariaDB, the live-dossiq lane's run.
