## ADDED Requirements

### Requirement: A committed move fires the transitioned event, whoever wrote it

When a save changes an object's lifecycle field along exactly one declared
transition, and the save was not made by `TransitionEngine::transition()`,
OpenRegister MUST dispatch `ObjectTransitionedEvent` after the save with that
transition's action, the from and to states and the acting user. A move made by
`transition()` MUST fire the event exactly once. A listener that throws MUST NOT
undo the committed save.

#### Scenario: a plain save along an edge fires the event

- GIVEN an object in state a whose lifecycle lists an edge `start` from a to b
- WHEN a client saves the object with its lifecycle field set to b, without calling `transition()`
- THEN the save succeeds
- AND one `ObjectTransitionedEvent` is dispatched with action `start`, from a and to b

#### Scenario: a move through transition() fires the event once

- GIVEN the same object in state a
- WHEN `transition()` is called with action `start`
- THEN exactly one `ObjectTransitionedEvent` is dispatched for that move

#### Scenario: a save that does not move the state fires nothing

- GIVEN the same object in state a
- WHEN a client saves it with another property changed and the lifecycle field still a
- THEN no `ObjectTransitionedEvent` is dispatched

#### Scenario: a listener that throws does not undo the move

- GIVEN a listener on `ObjectTransitionedEvent` that throws
- WHEN a client saves the object from a to b along `start`
- THEN the object is stored in state b
- AND the failure is logged at ERROR with the object's uuid and the action
