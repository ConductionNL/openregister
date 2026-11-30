# Tasks

## 1. Scale and resolver

- [x] 1.1 `ClassificationScale` reads `administratorClearance` (`top` default, `groups`) and answers whether it binds administrators
- [x] 1.2 `ClearanceResolver::forAdministrator()` resolves from the groups on a binding scale, the top level otherwise
- [x] 1.3 `ClassificationDeclarationValidator` refuses a value other than `top` or `groups`

## 2. Both layers

- [x] 2.1 `ClassificationReadGate` (one-object check) passes the administrator's groups to the resolver
- [x] 2.2 `ClassificationListTerm` clears an administrator through the resolver (top on a default scale, groups on a binding one)
- [x] 2.3 `MagicRbacHandler` applies the classification term to an administrator on a binding scale, in the QueryBuilder filter and the raw-SQL conditions; the rest of the administrator bypass is unchanged
- [x] 2.4 Reads that skip RBAC for an administrator (`_rbac: false`, as `ObjectsController` sets for every admin read) still carry a binding scale's classification term. `MagicRbacHandler::applyAdministratorClassification()` and `administratorClassificationSql()` add it in `MagicSearchHandler::applyAccessControlFilters()` (list, count and the one-object access check) and in `boundaryConditionsSql()` (the union path). `MagicMapper::findInTable()` does the same on the full bypass, and `crossTableHitIsReadable()` checks such a hit instead of returning it. Before this fix, the 2.3 term was only reached by a scoped read, which is never an administrator's. Found live while running 3.2. Tests: `MagicRbacClassificationTest` (2 new), `MagicSearchHandlerAccessConditionsGoldenTest`, `MagicMapperFindInRegisterSchemaTableAccessControlTest`, `MagicMapperFindAcrossAllMagicTablesAccessControlTest` (1 new each; each fails on the old code).

## 3. Verification

- [x] 3.1 Unit tests for every path above
- [x] 3.2 Live: an administrator outside the team gets 404 on a team-only object and does not see it in the list (live lane, with dossiq's team-only case types)
  Verified 30 Nov 2026 on NC 34 + PostgreSQL 16 with this branch. dossiq development declares no team-only scale yet, so the check used a register/schema of its own: levels `open` and `team`, clearance `clsteam` -> `team`, default `open`, `administratorClearance: groups`, with one object at each level.
  - Before 2.4: admin2, an administrator outside `clsteam`, listed both objects and got 200 on the team object.
  - After 2.4: admin2 lists 1 object (`open`) and gets 404 on the team object, 200 on the open one.
  - admin, an administrator in `clsteam`, lists both and reads both (200).
  - A non-administrator outside the team lists 1 and gets 404, as before.
  - A schema without the key keeps the administrator bypass: admin2 lists all 43 dossiq cases, the same as admin.
