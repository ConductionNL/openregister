# Tasks: deleted-scans-skip-empty-tables

### Task 1: The deleted count and listing pass by tables without rows
- **spec_ref**: `openspec/changes/archive/2026-12-06-deleted-scans-skip-empty-tables/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows`
- **files**: `lib/Db/MagicMapper/EmptyTables.php`, `lib/Db/MagicMapper.php`, `tests/Unit/Db/MagicMapper/EmptyTablesTest.php`, `tests/Unit/Db/MagicMapper/MagicMapperDeletedRestoreTest.php`
- [x] Implement
- [x] Test

### Task 2: A window inside an empty window is 0 without a walk
- **spec_ref**: `openspec/changes/archive/2026-12-06-deleted-scans-skip-empty-tables/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-a-window-only-when-the-wider-one-holds-rows`
- **files**: `lib/Controller/DeletedController.php`, `tests/Unit/Controller/DeletedControllerTest.php`
- [x] Implement
- [x] Test
