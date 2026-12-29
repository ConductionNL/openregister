# Tasks

- [x] 1.1 Choose the guard: node right `flow.node.object-owner` for the author, `assign` (administrator or declared verb) for the run identity
- [x] 1.2 `owner` config on `object-write`, resolved per item as a template; explicit owner on create
- [x] 1.3 Owner change on update and on an unchanged upsert through `ObjectOwnershipService::assign()`
- [x] 1.4 `ownerUnresolved`, `owner` and `ownerChanged` on the `_write` record; dry run reports them
- [x] 1.5 Validator (delete, bulk, non-string), config form, node right, docs (`docs/features/flows.md`)
- [x] 1.6 `ObjectOwnershipService::mayAssign()`, asked per item about the stored or to-be-created record before writing; a handover of the run identity's own record is marked quiet for its caller
- [x] 1.8 Candidate lists, uid spelling from the directory, string or integer values only, `ownerChanged` in the step report
- [x] 1.7 Unit tests: `ObjectWriteNodeOwnerTest`, `ObjectOwnershipAssignVerbTest`
