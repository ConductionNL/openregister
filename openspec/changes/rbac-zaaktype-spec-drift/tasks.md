# Tasks: rbac-zaaktype-spec-drift

## 1. Spec

- [x] 1.1 Drop the schema-listing clause from the two deny scenarios and add one scenario that says schema metadata stays readable.
- [x] 1.2 Rewrite "Define full access for a group" in the four CRUD verbs.
- [x] 1.3 Write the delta in `specs/rbac-zaaktype/spec.md` and apply it to `openspec/specs/rbac-zaaktype/spec.md`.

## 2. Tests

- [x] 2.1 `PermissionHandlerZaaktypeGroupRulesTest`: a group named on every verb may use all four, and a user outside the group is refused on each with "does not have permission".
- [x] 2.2 Link each of the scenarios above to its tests in its `@e2e exclude` reason.
