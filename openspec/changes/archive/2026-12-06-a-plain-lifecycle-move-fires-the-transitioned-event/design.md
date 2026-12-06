# Design: a plain lifecycle move fires the transitioned event

## D-1 Where

A listener on `ObjectUpdatedEvent` (post-save, same request). It reads the
object's lifecycle declaration, compares the stored and saved values of the
lifecycle field, and returns early when the field did not change.

## D-2 Which transition

The same resolution the save path used to judge the move:
`LifecycleTransitionResolver` (through the edit reader that
`LifecycleValidationListener` uses) on the old and new data. In `edges` mode
that is the edge out of the old state into the new one. When no single
transition matches (a free move the declaration allows, or an ambiguous
graph), no event is dispatched: the event names an action, and there is none.

## D-3 Not twice

`TransitionEngine` saves through `LifecycleWriteBoundary::declaringAction()`,
which declares the action for the object's uuid in `LifecycleActionContext`
until the write returns. `ObjectUpdatedEvent` fires inside that write, so the
listener sees `declaredFor(uuid) !== null` for every engine move and skips it.
The engine then dispatches its own event as today. Task 1.3 checks that the
system path (`runningAsSystem()`) declares too; if it does not, it is made to.

## D-4 Actor and automatic

The actor is the session user, as the engine reads it. `automatic` is true only
when the write happens inside an auto-transition pass applying that action
(`applyingAction()`), the engine's own rule.

## D-5 A listener that throws

Caught and logged at ERROR with the object uuid and the action, as
`TransitionEngine::dispatchTransitioned()` does: the move is committed.
