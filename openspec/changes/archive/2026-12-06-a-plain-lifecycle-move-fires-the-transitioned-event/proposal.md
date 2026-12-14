# A plain lifecycle move fires the transitioned event

## Why

A client can move an object along a declared transition with a plain save
(`PUT` on the object, or `ObjectService::saveObject()`), without calling
`TransitionEngine::transition()`. The save path judges that move like any
other: `LifecycleValidationListener` resolves the transition from the from and
to states, runs its authorization, condition and guard, and
`LifecycleActionListener` runs its actions. Measured on NC 34 + PG 16 with OR
main on 6 December 2026: a `PUT` along a listed edge moves the object.

But only `TransitionEngine` dispatches `ObjectTransitionedEvent`. So the same
committed move fires the event when it went through `transition()` and stays
silent when it went through a plain save. The spec sends post-move work
(records, notifications, derived fields) to listeners of that event, so a plain
save skips all of it.

dossiq hits this when it moves a case's status onto the `edges` mode (dossiq
change `case-status-on-the-openregister-edges-lifecycle`, task 2.3): its
`CaseMoveEffects` listener writes the case's status record and runs the edge's
automatic actions on `ObjectTransitionedEvent`. A case moved by a plain save
would have no record and no actions.

## What changes

- After a save that changed an object's lifecycle field along a declared
  transition, and that was not made inside `transition()`, OpenRegister
  dispatches `ObjectTransitionedEvent` with that transition's action, the from
  and to states, and the acting user.
- A move made through `transition()` keeps firing the event exactly once: the
  save it makes is marked (`LifecycleWriteBoundary::declaringAction()`), and the
  post-save dispatch skips a marked save.
- The dispatch uses the engine's rule for a post event: a listener that throws
  is logged at ERROR and never undoes the committed save.

## Impact

- Every app listening to `ObjectTransitionedEvent` now also hears moves made by
  plain saves. That is the event's contract ("the object moved along this
  transition"), not a new meaning.
- No API change. No change to what a save accepts or refuses.
