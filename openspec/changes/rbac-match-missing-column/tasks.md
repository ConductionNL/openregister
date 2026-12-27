# Tasks: rbac-match-missing-column

- [x] 1.1 A column-existence check for the RBAC match SQL that reads columns through the mapper's column cache (`MagicMapper::tableColumnSet()`, prefixed and lowercased table name, only successful reads cached), passed to `MagicRbacHandler` through `MagicRbacSettings::$tableColumns` and to `RuleColumns` through `RbacAccessCall::columns()`.
- [x] 1.2 Apply it on the allow path and the conditional deny path (`MagicRbacHandler::ruleCaller()`, `negatedConditionalDenials()`).
- [x] 1.3 Apply it on the QueryBuilder search path (`applyRbacFilters`, through the same `ruleCaller()`).
- [x] 1.4 Unit tests per scenario in `tests/Unit/Db/MagicMapper/RuleOnAMissingColumnTest.php` (column present, absent, nested path, deny on a missing column, QueryBuilder path, failed read, call without a table) and this spec delta.
- [x] 1.5 One integration test against a real table: `testRealTablesRunAndOnlyTheTableWithTheColumnGrants` runs the compiled conditions on two SQLite tables, one without the column, with the columns read from the database itself; without the fix it fails with `no such column: depublication_date`.
- [x] 1.6 The scoped-token ceiling (`TokenCeiling`) judges its condition against the call's table through the same check; `TokenCeilingTest::testAConditionOnAColumnTheQueriedTableLacksReachesNoRow` (story #17445).
