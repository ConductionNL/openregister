# Tasks

## 1. Server

- [x] 1.1 `AuditTrailMapper::countTrail()` + `AuditTrailMapperInterface::countTrail()`: COUNT(*) with findTrail()'s filters.
- [x] 1.2 `LogService::countAllLogs()` counts with `countTrail()` instead of reading every row.

## 2. Verification

- [x] 2.1 PHPUnit: `AuditTrailCountTrailTest` (migrated SQLite: the count equals the unbounded list's row count for 13 filter shapes; an unsupported `created` operator is refused), `LogServiceTest` (no list read for a count).
- [x] 2.2 Live on the sandbox reference stack: list answers identical to main, TTFB before and after, in the PR body.
