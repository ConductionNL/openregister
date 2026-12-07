# Export row grants for a named object

## Why

A planninq project manager cannot export their own project (live-7, 7 Dec
2026: `project-export.spec.ts` 'a manager exports the project and gets the
zip', red on NC34 + PG16). planninq's project export asks the export gate per
schema. Its schemas declare no `export` grant, so the gate falls back to
`read`, and every planninq read grant is a row grant
(`{"group": "authenticated", "match": {"managers": {"$contains": "$userId"}}}`).
The gate asks with no object, a row grant cannot be decided without the row,
and the export is refused with `export-right-missing`.

Coordinator decision, delegated by Ruben (COORDINATOR-QUEUE 2026-12-07T01:23Z):
do NOT declare a broad `export` grant on planninq's schemas, because that would
open OpenRegister's generic export to every authenticated user. Instead
OpenRegister evaluates conditional (row) grants when an export is asked for a
named object. That widens no data exposure and is reversible.

## What changes

- `ExportGuardInterface::refusalFor()` (and `ExportGate`) take an optional
  `?ObjectEntity $object`: the one object the export is about.
- `ExportRightService::refusalFor()` / `refusalForUid()` pass it, with its
  owner, to the permission handler, which evaluates a `match` rule against it.
- Without an object nothing changes: a schema-level export of every row still
  needs an unconditional grant.

## Impact

Additive, optional parameter; every existing caller is unchanged. Consumer:
planninq `ProjectExportService` names the project it exports.
