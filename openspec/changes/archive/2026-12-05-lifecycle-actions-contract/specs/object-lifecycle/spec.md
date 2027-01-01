## ADDED Requirements

### Requirement: A consuming app asks which moves an object may make

OpenRegister SHALL publish `LifecycleActionsInterface::availableActions(objectId)` as a kernel contract, answered by the engine behind the transitions endpoint, so an app can refuse a move by the schema's declared lifecycle before a side effect it cannot take back, without a copy of the transition table.

#### Scenario: An app reads the moves of a declared lifecycle

- **GIVEN** a schema whose `x-openregister-lifecycle` lets `signed` move only to `sent`
- **WHEN** an app resolves `LifecycleActionsInterface` and asks for a signed object's actions
- **THEN** the answer SHALL hold one action whose `to` is `sent`
- @e2e exclude {asserted in tests/Unit/Kernel/LifecycleActionsBindingTest.php; the answer is TransitionEngine::availableActions, covered with the transitions endpoint}
