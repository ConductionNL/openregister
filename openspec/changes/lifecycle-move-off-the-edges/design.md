# Design: lifecycle-move-off-the-edges

## D-1 One mark, read by the one check

`LifecycleActionContext` already carries a per-object stack of "running as the
system for app X" marks (`enterSystem()` / `leaveSystem()`), read by the audit
trail. This change adds a second stack in its own class, `LifecycleOffEdgeMarks`
(`enter(uuid, app)` / `leave(uuid)` / `appFor(uuid)`; the context is at its
public-method limit), released in a `finally` like the others so a refused write
never leaves it behind. `LifecycleTransitionResolver::movesOffTheEdges()` reads it. `LifecycleValidationListener::transitionRefusal()`
returns no refusal while the mark is set for the object being saved. Nothing
else reads it.

## D-2 What the service checks

`LifecycleOffEdgeMove::moveOffTheEdges()` loads the object, reads its lifecycle
annotation and resolves its transitions the way the engine does (edges mode
through `LifecycleEdgeResolver`). It refuses with `lifecycle-off-edge-refused`
and a reason when: the schema has no lifecycle; `toState` is empty, equal to the
current state, or not one of the known states (`initial` when it is a constant,
and every `from` and `to`); `app` or `reason` is empty. Then it saves only the
lifecycle field inside the mark, as the system for `app` (the existing
`enterSystem()` mark, so read and update checks are the calling app's, exactly
as in `transitionAsSystem()`).

## D-3 No event, an audit row

A move off the transitions has no action name, so `ObjectTransitionedEvent` is
not fired; the plain-move announcer already ignores a save that no declared
transition matches. The caller records what it needs itself (dossiq writes its
status record and retimes). The audit trail row carries `offEdge: true`, the
app and the reason.

## D-4 Published contract

`OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleOffEdgeMoveInterface`,
bound in OpenRegister's container to the service. Apps type-hint the interface
(dossiq ADR-084).
