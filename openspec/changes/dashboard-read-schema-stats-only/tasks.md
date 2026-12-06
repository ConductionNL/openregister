# Tasks

## 1. Server

- [x] 1.1 `DashboardController::index` reads `_schemas=stats`; `DashboardService::getRegistersWithSchemas()` takes `schemaStatsOnly`; a schema entry is `{ id, stats }` in that mode, the full entry otherwise.

## 2. Client

- [x] 2.1 The dashboard store reads `_schemas=stats` and joins each register's schema entries with the schema store's list (`joinDashboardSchemas`); when a schema is not in the list or a read fails, it reads the full answer.

## 3. Verification

- [x] 3.1 PHPUnit: `DashboardServiceSchemaStatsOnlyTest`, `DashboardControllerTest`; Jest: `dashboardSchemaJoin.spec.js`, the dashboard store specs.
- [x] 3.2 Live on the sandbox reference stack with a fleet's registers: TTFB and bytes before and after, the joined store state equal to the full answer, in the PR body.
