# The export multi-tenancy scenario says what an administrator and a user get

## Why

The scenario "Export with multi-tenancy control" says `_multi=false` calls `searchObjects()` with `_multitenancy: false` and also that only the user's own organisation is exported. For an administrator those contradict each other. `ExportService::exportSelection()` lets only an administrator lift the boundary (openregister#23297, raised on #23283).

## What changes

The scenario is replaced by two: an administrator who exports with `_multi=false` lifts the boundary (`_multitenancy: false`), a non-administrator stays inside the organisation (`_multitenancy: true`). Each carries `@e2e exclude` pointing at the `ExportServiceTest` method that asserts it. No code changes.
