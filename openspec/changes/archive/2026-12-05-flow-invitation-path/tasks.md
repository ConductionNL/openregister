# Tasks: flow-invitation-path

## 1. Design

- [x] 1.1 Pick the store: a `flow_shares` table or the object grant primitive widened to `(kind, id)`. Write it down in `design.md`.
      > 5 Dec 2026 (or-x6): neither option as written. `shared-credentials-and-flows` had already landed the flow's own share list (`shared_with` + derived `shared_users`/`shared_groups` on `openregister_flows`); a `run` entry IS the invitation. Written down in design.md D1.

## 2. Build

- [x] 2.1 The store and its mapper, with a migration.
      > 5 Dec 2026 (or-x6): shipped by `shared-credentials-and-flows` (columns, migration, `Flow::applyShares()` as the only writer). No second store built (design.md D1).
- [x] 2.2 Routes to invite and to withdraw, owner or administrator only.
      > 5 Dec 2026 (or-x6): `PUT /api/flows/{id}/shares` (FlowShareController::updateShares, behind `FlowService::assertEditable()`): owner or administrator; withdrawing is a PUT without the entry. Live: the colleague inviting themselves gets 403/404 and the list stays empty.
- [x] 2.3 `FlowRunAuthorization` admits an invited principal; `canDispatch()` reads the same decision.
      > 5 Dec 2026 (or-x6): `FlowRunAuthorization::shareVerdict()` admits a `run` share (user or group). `canDispatch()` agrees on the one fact they share, ownership; an invitation never changes it (design.md D3, asserted in FlowInvitationTest).
- [x] 2.4 `flow.update` no longer stands in for an invitation in the run decision.
      > 5 Dec 2026 (or-x6): `flow.update` plays no part in the run decision (only unowned-flow visibility for adoption, and `test()`'s authoring loop, which is editing and out of scope). Spec delta MODIFIES REQ-FRH-001 accordingly.

## 3. Tests

- [x] 3.1 Unit: invited user, invited group, withdrawn invitation, uninvited colleague, with `canDispatch()` asserted beside each.
      > 5 Dec 2026 (or-x6): tests/Unit/Service/Flow/FlowInvitationTest.php, 7 tests / 16 assertions green (invited user, invited group, withdrawn, uninvited, read share, withdraw on a stored flow, unowned-and-invited), `canDispatch()` asserted beside each; FlowRunAuthorizationTest 13 green.
- [x] 3.2 Extend `tests/e2e/ci/flow-run-refusal.spec.ts` with the invite and withdraw path.
      > 5 Dec 2026 (or-x6): live on NC 34 + PostgreSQL 16 (sandbox, php -S): 5 passed, twice (uninvited refused holding flow.update, retry refused, self-invite refused, invite runs / withdraw refuses, group invite runs / read share 403). The spec as it was on main fails on the same instance (expected flow.update to run another's flow: 404).
