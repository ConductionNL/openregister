# Tasks

## 1. Server

- [x] 1.1 One schema read for counts and expansion: `RegisterStatistics::schemasOf()` public, `schemaCounts(schemasById)`, `RegisterListExtension::$schemasById`, `RegisterSerializer::warmSchemaCache(known)`.
- [x] 1.2 `RegistersController::auditTotalsOfPage()`: the page's audit totals in one grouped read (admins only), per-register count as fallback.

## 2. Verification

- [x] 2.1 PHPUnit: `RegisterSerializerWarmCacheTest` (caller's schemas not read again; a wholly read page reads nothing), `RegistersControllerTest` (grouped read, fallback, non-admin makes no read), `RegistersControllerIndexGoldenTest` fixture re-recorded (one schema read, one grouped audit read).
- [x] 2.2 Live on the sandbox reference stack with a fleet's registers: TTFB before and after, answers byte-identical, in the PR body.
