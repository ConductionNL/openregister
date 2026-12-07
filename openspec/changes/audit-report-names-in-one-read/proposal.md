# The audit report reads its object names in one read

## Why
`GET /api/reports/audit` (xlsx/ods/csv) names the most active objects, up to
500 of them, with one `ObjectService::find` per object, each resolving its
magic table on its own. At a few hundred audited objects that is most of the
request (ADR-124 API rule: every request <= 100 ms).

## What changes
The names are read with one `findMultipleAcrossAllMagicTables` call (no RBAC or
tenant filter, soft-deleted objects excluded, exactly as the per-object find
was called). Same answer; a failing cross-table read falls back to the per-object finds.

## Impact
lib/Service/Audit/AuditReport.php (optional `MagicCrossTableReaderInterface`, DI-bound). No API change.
