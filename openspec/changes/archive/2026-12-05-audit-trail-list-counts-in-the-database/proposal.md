# The audit-trail list counts its total in the database

## What was wrong

`GET /api/audit-trails` without a cursor (the plain list: dossiq's organisation
timeline in its manifest, OR's clear-audit-trails dialog, API callers) answers
`total` from `LogService::countAllLogs()`, which read **every** matching audit row
unbounded, hydrated each into an `AuditTrail` entity and `count()`ed the array.
The cost grows with the audit table: with 4,028 rows a 50-row page took
112-126 ms (60 ms of it the count), over the 100 ms API rule, and an install with
a long trail reads all of it on every list request.

## What changes

- `AuditTrailMapper::countTrail(array $filters)` (and on `AuditTrailMapperInterface`):
  `SELECT COUNT(*)` with exactly the filters `findTrail()` applies (system
  variables and unknown columns ignored, `FILTER_ALIASES`, comma lists, `IS NULL`,
  action prefixes, `created` ranges; an unsupported `created` operator is refused
  as by the list).
- `LogService::countAllLogs()` returns `countTrail()`. As before it counts the
  filters only (no search), so `total` is unchanged.

## Out of scope

- The cursor path (the OR Audit trails page), which already counts nothing.
- `EndpointLogMapper::findPage()` counts the same way (a read of every log); its
  callers are not on a budget page.
