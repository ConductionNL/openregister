# Design: flow-invitation-path

## D1. The store: the flow row's own share list (neither option as written)

The proposal offered two stores: a new `flow_shares` table, or the object
grant primitive widened to `(kind, id)`. By the time this change was picked
up, `shared-credentials-and-flows` (group 6, flow sharing) had already landed
a third shape that does what option 1 asked for without a second table:

- `openregister_flows.shared_with` holds the list of `{type, id, permission}`
  entries (`type` is `user` or `group`, `permission` is `read` or `run`), and
  `shared_users` / `shared_groups` are derived columns the list queries match.
  `Flow::applyShares()` is their only writer, so the list and the columns
  cannot drift.
- `GET|PUT /api/flows/{id}/shares` read and replace that list. Both go through
  `FlowService::assertEditable()`, so only the owner or an administrator may
  invite, and withdrawing an invitation is a `PUT` without that principal.
- `FlowRunAuthorization::verdictFor()` admits, in order: an administrator, the
  owner, then a principal holding a `run` share, directly or through a group
  (`FlowViewer::mayRun()`). A `read` share is visibility only.

Choosing it: an invitation to run one flow IS a `run` share on that flow.
Building a `flow_shares` table beside `shared_with` would give the same fact
two stores; widening the object grant primitive would touch every reader of
object grants for a row that is not an object. So this change adopts the
shipped share list as the invitation store and builds no new one. That is the
conservative choice the proposal asked for (a store that "says what it is",
scoped to flows), without duplicating state.

## D2. `flow.update` no longer stands in

`flow.update` was the run bar until the 5 December decision (Ruben) that
running a flow that is not yours takes a `run` share. The upgrade shared each
existing flow with the groups that held `flow.update` (run) and `flow.read`
(read), so nobody lost a flow. `FlowRunAuthorization::RIGHT` (`flow.update`)
now only lets a caller see an unowned flow so that they can adopt it; it plays
no part in the run decision. `FlowRunnableGuard::refusalUnlessMayEditFlow()`
still asks `flow.update` for `test()` with `startAt` or pins: that is the
authoring loop, and editing keeps its right (out of scope here).

## D3. The dispatch check agrees

`Flow::canDispatch()` answers "may a trigger dispatch this flow at all":
enabled and owned. It is deliberately not an identity check (ADR-099). The run
decision agrees with it on the one fact they share: an unowned flow is refused
by both, the administrator included. An invitation, granted or withdrawn,
never changes `canDispatch()`, because whether the flow can run at all does
not depend on who else may start it. The unit test asserts both beside each
case.
