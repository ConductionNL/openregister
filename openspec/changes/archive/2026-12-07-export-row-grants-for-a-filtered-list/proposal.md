# Export row grants for a filtered list

## Why

An employee cannot export their own expense claims from humaniq (helper-humaniq-1,
7 Dec 2026: `hr-list-export.spec.ts:234` 'an employee exporting their own expenses
gets only their own claims', red on NC34 + PG16 + OpenRegister main). A manager
cannot export the Employees list of their own team either
(`standard-reports-and-builder.spec.ts:279`). Both lists export through
`GET /api/objects/{register}/{schema}/export`, which asks the export gate with no
object. humaniq's `Expense` and `Employee` schemas declare no `export` grant, so
the gate falls back to `read`, and the employee's read grant is a row grant:

```json
{"group": "authenticated", "match": {"userId": "$userId"}}
```

A row grant cannot be decided without a row, so the export is refused with
`export-right-missing`, although every row the file would hold is one the caller
can already read on the list it was exported from.

`export-row-grants-for-a-named-object` (REQ-EXP-002, archived 7 Dec) fixed this
for an export about ONE object. A list export has no single object. The
coordinator decision, delegated by Ruben (COORDINATOR-QUEUE 2026-12-07T04:54:40Z),
says: no broad `export` grant on humaniq schemas; if an own-rows list export needs
more than named objects, write it as an OpenRegister change. This is that change.

## What changes

- A list export (`ObjectExportController::export`, and the whole-set and selection
  bulk actions) by a caller whose ONLY matching grant on the schema's effective
  export verb is a row grant (a rule with a `match` condition) is no longer
  refused up front. It runs, and the rows are read with that same row condition
  applied, so the file holds exactly the rows the caller's grant selects.
- This applies only where the effective verb is the `read` fallback (the schema
  declares no `export` key). The rows are already fetched through
  `searchObjects(_rbac: true)`, which applies the read grant's `match` per row,
  so the file can never hold a row the caller could not page to on the list.
- A schema that DOES declare an `export` key with a `match` rule keeps refusing a
  list export (the row fetch filters by `read`, not by `export`, so the two could
  differ). That case is out of scope until a consumer needs it.
- A caller with no matching grant at all is refused as before.

## Impact

- `ExportRightService::refusalUnlessHeld()` (and the interface's docs): a no-object
  ask on the read fallback is held when the caller holds a row grant on `read`.
- No change to which rows a caller can see; the export audit records the run with
  its row count as before.
- Consumers: humaniq (`hr-list-export` REQ-HLE-001 self-service scenario, the
  manager Employee export in standard reports), planninq and any app whose
  self-service lists rely on row grants. No consumer code changes.
