# Tasks

- [x] Decide which callers need `_rbac: false` (background jobs, imports, the public and anonymous read paths) before turning the check on
- [ ] Evaluate `verifyRbacPermission('read', ...)` in `find()` of both mappers when `_rbac` is true
- [ ] Unit tests for both scenarios and the `@e2e exclude` on "Read RBAC is active"
