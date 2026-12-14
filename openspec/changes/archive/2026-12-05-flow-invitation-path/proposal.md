---
kind: code
depends_on: [flow-runs-honour-their-declaration]
---

# Proposal: flow-invitation-path

## Summary

A flow's `private` scope means "owner, administrators and invited
principals". Flows have no way to invite anyone. Today the `flow.update`
right stands in for "invited", which is a whole-instance right, not a grant
on one flow. This change gives a flow its own invitations.

## Where this came from

Task 5.1 of `flow-runs-honour-their-declaration` named the gap and left it
open on purpose. The decision recorded then (or-12, 5 December 2026, in
COORDINATOR-QUEUE.md): keep `flow.update` as the stand-in and build the
invitation path as its own change. This is that change.

## The choice to make first

The grant primitive of `object-level-sharing-and-private-scope` is keyed by
object uuid. A flow lives in `openregister_flows`, not in a magic table, so
it has no object uuid in that sense. Two ways:

1. A `flow_shares` table: flow id, principal type (user or group),
   principal id, granted by, granted at. Small, and it says what it is.
2. Widen the grant primitive to any row kind, keyed by `(kind, id)`. One
   primitive for everything, but it touches every reader of object grants.

The design phase picks one. Option 1 is the conservative default.

## What changes

- An owner or administrator can invite a user or a group to run one flow,
  and take the invitation back.
- `FlowRunAuthorization` (the one place that decides a run) admits an
  invited principal, and `canDispatch()` agrees with it.
- `flow.update` stops being the stand-in for an invitation once this lands;
  it keeps meaning what its name says.

## Out of scope

Invitations to edit a flow. Running is the gap; editing keeps its right.
