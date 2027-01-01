## ADDED Requirements

### Requirement: An app may move an object off its declared transitions, audited

OpenRegister MUST offer `LifecycleOffEdgeMoveInterface::moveOffTheEdges()`,
which writes only the lifecycle field to a state the lifecycle knows, as the
system for the calling app, without judging the move against the declared
transitions. It MUST refuse an unknown state, the current state, an object
without a lifecycle, and an empty app or reason. No guard, action or
`ObjectTransitionedEvent` runs. The audit row MUST name the app and the reason.

#### Scenario: a stuck object is moved to a state no edge reaches

- GIVEN an object in the edges mode in state a, and a known state c no edge from a reaches
- WHEN an app calls `moveOffTheEdges(object, c, app, reason)`
- THEN the object is in state c
- AND the audit row says it was moved off the transitions for that app, with the reason

#### Scenario: an unknown state is refused

- GIVEN the same object
- WHEN an app asks to move it to a state the lifecycle does not know
- THEN the move is refused with `lifecycle-off-edge-refused`
- AND the object stays in state a

#### Scenario: an ordinary save of the same move is still refused

- GIVEN the same object
- WHEN a client saves state c without the contract
- THEN the save is refused with `lifecycle-invalid-transition`
