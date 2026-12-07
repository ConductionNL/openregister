# Tasks

## 1. The export gate

- [ ] 1.1 `ExportRightService::refusalUnlessHeld()`: for an ask with no object on the `read` fallback (no `export` key declared), hold the verb when the caller is in the group of a `read` rule that carries a non-empty `match` (reuse `PermissionHandler`'s rule helpers, `getAuthorizedGroups()` / the match-rule detection; no fourth match evaluator, ADR-011). A declared `export` key with only row grants keeps refusing (design D-2). Verify: unit tests for (a) row grant on read, no export key, no object: held; (b) same with an `export` key carrying only a row grant: refused `export-right-missing`; (c) caller outside every grant's group: refused; (d) unconditional deny on the verb: refused.
- [ ] 1.2 Confirm every list-export path reads its rows with `_rbac: true` for a non-admin (`ExportService` CSV/TSV/JSON/XML/Excel/ODS/PDF row fetch, `ExportWholeSetAction`, `ExportSelectionAction`, scheduled export runs act as their owner). A path that reads without RBAC keeps refusing row-grant holders. Verify: a unit or integration test per path that a row-grant holder's file holds only their matching rows.

## 2. Verification

- [ ] 2.1 Live on NC34 + PG16: humaniq `tests/e2e/spec-coverage/hr-list-export.spec.ts` 'an employee exporting their own expenses gets only their own claims' green (two own claims in the file, the other claim absent); humaniq `standard-reports-and-builder.spec.ts:279` (manager Employee export) green.
- [ ] 2.2 Spec delta synced to `openspec/specs/authorization-rbac/spec.md` on archive.
