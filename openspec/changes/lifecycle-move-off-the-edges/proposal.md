# Lifecycle: an audited move off the declared transitions

## Why

Under a declared lifecycle (static `transitions` or `edges`) OpenRegister's save
check refuses any write of the lifecycle field that no transition allows. That
is right for every ordinary write. It also removes the one repair tool an app
may need: dossiq lets an administrator set a case to any status of its own case
type, for a case that got stuck (`transition-freeform`). Measured on 6 December
2026 with dossiq's case schema in the edges mode: that move is refused (500,
`No transition allows moving "status" ...`), and `SystemApproval` cannot carry
it, because `transitionAsSystem()` needs a declared action.

dossiq is moving its case status onto the edges mode (dossiq change
`case-status-on-the-openregister-edges-lifecycle`, tasks 4.1 and 4.3). It cannot
switch while this repair move has no road.

## What changes

- A published contract `LifecycleOffEdgeMoveInterface` with one method,
  `moveOffTheEdges(objectId, toState, app, reason)`: OpenRegister writes only
  the lifecycle field to `toState`, as the system for `app`, without judging the
  move against the declared transitions.
- The calling app is responsible for checking its caller (as with
  `transitionAsSystem()`). OpenRegister still refuses: an object whose schema
  declares no lifecycle; a `toState` that is not a state the lifecycle knows
  (its `initial`, or any `from` or `to` of the transitions the object resolves);
  a `toState` equal to the current one; an empty `app` or `reason`.
- No transition's guard or actions run, and no `ObjectTransitionedEvent` is
  fired: there is no transition. The audit trail row says the move was made off
  the transitions, as the system for `app`, with the `reason`.

## What does not change

Every other write is judged as before. `transitionAsSystem()` keeps needing a
declared action.

## Impact

New `Kernel/Contracts/Compliance/LifecycleOffEdgeMoveInterface`, a service that
implements it, a mark on `LifecycleActionContext` that `LifecycleValidationListener`
reads, the audit trail row, unit tests, a docs section in
`docs/features/workflow-automation.md`.
