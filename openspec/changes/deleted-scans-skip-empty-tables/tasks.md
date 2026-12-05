# Tasks: deleted-scans-skip-empty-tables

### Task 1: The deleted count and listing pass by tables without rows
- **spec_ref**: `openspec/changes/deleted-scans-skip-empty-tables/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows`
- **files**: `lib/Db/MagicMapper/EmptyTables.php`, `lib/Db/MagicMapper.php`, `tests/Unit/Db/MagicMapper/EmptyTablesTest.php`, `tests/Unit/Db/MagicMapper/MagicMapperDeletedRestoreTest.php`
- [x] Implement
- [x] Test
