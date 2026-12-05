# Tasks: flow-invitation-path

## 1. Design

- [ ] 1.1 Pick the store: a `flow_shares` table or the object grant primitive widened to `(kind, id)`. Write it down in `design.md`.

## 2. Build

- [ ] 2.1 The store and its mapper, with a migration.
- [ ] 2.2 Routes to invite and to withdraw, owner or administrator only.
- [ ] 2.3 `FlowRunAuthorization` admits an invited principal; `canDispatch()` reads the same decision.
- [ ] 2.4 `flow.update` no longer stands in for an invitation in the run decision.

## 3. Tests

- [ ] 3.1 Unit: invited user, invited group, withdrawn invitation, uninvited colleague, with `canDispatch()` asserted beside each.
- [ ] 3.2 Extend `tests/e2e/ci/flow-run-refusal.spec.ts` with the invite and withdraw path.
