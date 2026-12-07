# Design

`resolveAction(action, claimedVerbs)` already returns `handle` when `handle` is claimed; nothing passed a claim.
The compiler is constructed per schema with `declaredActions` (DeclaredActions::names of the schema configuration),
both in `PermissionHandler::compileDepartmentMatrix()` and in `previewDepartmentMatrix()`. Passing those as the claimed
verbs is the narrowest change: a schema claims `handle` by declaring it, which it must already do before its
authorization block may use the verb (the action vocabulary rule).

Rejected: compiling `handle` to both `handle` and `update`. A row that wants `update` names it; folding one verb into
two would widen rows beyond what was written.
