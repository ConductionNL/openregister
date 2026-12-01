# Referenced-by reads every supported database

## Why

The reverse view (`GET .../referenced-by`, `ReferencedByService`) answered `total: 0` for every
object on MySQL/MariaDB. Two causes, both found live on NC 34 + MariaDB by the dossiq
case-objects-hinge e2e (dossiq#7305):

1. `MagicTableHandler::fetchMagicTableRows()` listed the magic tables from `pg_tables`, a
   PostgreSQL-only catalogue. On MySQL/MariaDB the query failed, the failure was logged and
   swallowed, and `getExistingRegisterSchemaTables()` returned `[]`, so the reverse view had no
   table to look in.
2. `_relations_contains` matched a relation only by its exact value. A property of format `uri`
   (dossiq `caseObject.objectUrl`) is stored in `_relations` as the object URL ending in
   `/<uuid>`, so its referencing record was never found, on any database.

## What changes

- The magic tables are listed from `information_schema.tables`, scoped to the connection's own
  database (`CatalogueScope`), on every platform.
- `_relations_contains=<uuid>` matches a relation equal to the uuid or ending in `/<uuid>` (the
  uuid's LIKE wildcards escaped), on PostgreSQL and MySQL/MariaDB alike.

Not in this change: a referencing record's `_name` that its schema's `objectNameField` builds
through a `$ref` (dossiq `case | ...`) still shows the case uuid; that is a separate naming
change.

## Impact

- `lib/Db/MagicMapper/MagicTableHandler.php`, `lib/Db/MagicMapper/MagicSearchHandler.php`.
- Every caller of `getExistingRegisterSchemaTables()` sees the magic tables on MySQL/MariaDB.
- Every `_relations_contains` search also finds URI-shaped relations.
