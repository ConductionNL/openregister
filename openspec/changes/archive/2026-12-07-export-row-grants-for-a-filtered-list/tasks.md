# Tasks

## 1. The export gate

- [x] 1.1 `ExportRightService::refusalUnlessHeld()`: for an ask with no object on the `read` fallback (no `export` key declared), hold the verb when the caller is in the group of a `read` rule that carries a non-empty `match` (reuse `PermissionHandler`'s rule helpers, `getAuthorizedGroups()` / the match-rule detection; no fourth match evaluator, ADR-011). A declared `export` key with only row grants keeps refusing (design D-2). Verify: unit tests for (a) row grant on read, no export key, no object: held; (b) same with an `export` key carrying only a row grant: refused `export-right-missing`; (c) caller outside every grant's group: refused; (d) unconditional deny on the verb: refused.
      7 Dec (helper-dossiq-4): built as `ExportRightService::refusalForFilteredList()` beside
      `refusalUnlessHeld()`, which stays as it was (design D-5: the gate cannot tell how its caller
      reads rows, so the list path opts in). After the ordinary refusal `export-right-missing` on the
      read fallback, the caller is held when a `read` entry with a non-empty `match` names them
      (`public`, `authenticated`, a group they are in via `IGroupManager::isInGroup`, or a `user`
      override), read through `getAuthorizedGroups()`; no condition is evaluated here, the row read
      does that. An enforced deny on `read` (`enforcedDenialFor`, no row) refuses, an unreadable
      block holds nothing. `tests/Unit/Service/Export/ExportRightServiceFilteredListTest.php`
      (10 tests): (a) held, deny pass asked about `read` with no row; (b) declared `export` row grant
      refused, evaluated `export`; (c) outside every group refused, a member of the rule's group held,
      a `user` override held; (d) enforced deny refused; plus an empty `match` is no row grant, an
      unreadable block and an anonymous caller (401) refuse, and `refusalFor()` / `refusalForUid()`
      still refuse the row-grant holder.
- [x] 1.2 Confirm every list-export path reads its rows with `_rbac: true` for a non-admin (`ExportService` CSV/TSV/JSON/XML/Excel/ODS/PDF row fetch, `ExportWholeSetAction`, `ExportSelectionAction`, scheduled export runs act as their owner). A path that reads without RBAC keeps refusing row-grant holders. Verify: a unit or integration test per path that a row-grant holder's file holds only their matching rows.
      7 Dec (helper-dossiq-4), per path:
      - `ObjectExportController::export` (CSV/TSV/JSON/XML/Excel/ODS/PDF): every format reads through
        `ExportService::fetchObjectsForExport()`, `searchObjects(_rbac: true)` as the session caller
        (`ExportServiceTest` asserts `_rbac` true on the fetch and the count). Opts in: asks
        `refusalForFilteredList()`; the three controller test files stub it.
      - `ExportWholeSetAction`, `ExportSelectionAction`: one bulk-job member per step, so the right is
        now asked about that row (`refusalForUid(..., object: $step->object)`, REQ-EXP-002's
        named-object path): a row grant decides each row and a row outside it is refused.
        `ExportWholeSetActionOutcomeTest` and `ExportSelectionActionTest` assert the row is passed.
      - Scheduled runs (`ExportProfileService::run`): the rows are read with no caller session, so not
        filtered by the owner's read grant. Keeps `refusalForUid()` without an object, so a row-grant
        owner stays refused (fail closed).

## 2. Verification

- [x] 2.1 Live on NC34 + PG16: humaniq `tests/e2e/spec-coverage/hr-list-export.spec.ts` 'an employee exporting their own expenses gets only their own claims' green (two own claims in the file, the other claim absent); humaniq `standard-reports-and-builder.spec.ts:279` (manager Employee export) green.
      7 Dec (helper-dossiq-4), sandbox NC 34.0.6 + PostgreSQL 16, OpenRegister at this change's branch,
      humaniq development f263d2d (seeded by its repair step):
      - `standard-reports-and-builder.spec.ts:279`: 1 passed; with main's `ExportRightService` and
        `ObjectExportController` put back, red (no download: the export answered 403).
      - `hr-list-export.spec.ts:234`: the export now runs and holds both own claims, and stayed red on
        'someone else's claim is not': the spec seeds that claim on the employee's OWN employee record,
        and humaniq derives a claim's `userId` from its employee, so the claim is the employee's and the
        list page shows it too (checked over the API as the employee: list and export both hold the
        same 3 rows; a claim filed on a second employee is in neither). Seeding the other claim on a
        second employee: 2 of 2 passed (`--repeat-each=2`). That spec fix is humaniq's; the patch is
        parked as `parked/humaniq-hr-list-export-other-claim-seed.patch` on the state branch.
      - Control on main for the same employee: `GET .../expense/export?type=csv` answers 403
        `export-right-missing`; on this branch it answers the 3 rows the list holds.
- [x] 2.2 Spec delta synced to `openspec/specs/authorization-rbac/spec.md` on archive.
