# Tasks

## 1. Scale and resolver

- [x] 1.1 `ClassificationScale` reads `administratorClearance` (`top` default, `groups`) and answers whether it binds administrators
- [x] 1.2 `ClearanceResolver::forAdministrator()` resolves from the groups on a binding scale, the top level otherwise
- [x] 1.3 `ClassificationDeclarationValidator` refuses a value other than `top` or `groups`

## 2. Both layers

- [x] 2.1 `ClassificationReadGate` (one-object check) passes the administrator's groups to the resolver
- [x] 2.2 `ClassificationListTerm` clears an administrator through the resolver (top on a default scale, groups on a binding one)
- [x] 2.3 `MagicRbacHandler` applies the classification term to an administrator on a binding scale, in the QueryBuilder filter and the raw-SQL conditions; the rest of the administrator bypass is unchanged

## 3. Verification

- [x] 3.1 Unit tests for every path above
- [ ] 3.2 Live: an administrator outside the team gets 404 on a team-only object and does not see it in the list (live lane, with dossiq's team-only case types)
