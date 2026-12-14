# Tasks: a-read-repairs-a-missing-column

- [x] 1.1 `MagicColumnDriftRetry` runs a read and, on an invalid-field-name failure anywhere in the exception chain (Nextcloud reason or Doctrine `InvalidFieldNameException`), runs a repair once and reads again (unit: `MagicColumnDriftRetryTest`)
- [x] 1.2 `MagicMapper::searchObjectsInRegisterSchemaTable()` and `runCountQuery()` read through it, the repair being `syncTableForRegisterSchema()` with a warning (unit: `MagicMapperColumnDriftReadTest`, red on main)
- [x] 1.3 Live on NC 34 + MariaDB 10.11 with dossiq development: column `catalogus` dropped from the caseType table, `_search=x` 500 on main, 200 with the fix, column re-added, one warning logged
