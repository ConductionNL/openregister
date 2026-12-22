## ADDED Requirements

### Requirement: A consuming app asks whether a create keeps its state

OpenRegister SHALL answer `LifecycleStatesQueryInterface::isKeepingStates()`
with true while an operation runs inside `LifecycleStatesKeeperInterface::keepingStates()` (including the
administrator's historic register import) and with false otherwise, so a
consuming app's own create-side listener can leave the state a historic import
carries. Asking SHALL NOT open a scope or lift any check.

#### Scenario: An app's create stamp leaves a historic row alone
@e2e exclude a PHP kernel contract with no screen of its own; asserted by PHPUnit (LifecycleStatesKeeperTest)

- **GIVEN** an operation running inside `keepingStates()`
- **WHEN** an app's create listener asks `isKeepingStates()`
- **THEN** the answer SHALL be true, and after the operation it SHALL be false

#### Scenario: Asking opens nothing
@e2e exclude a PHP kernel contract with no screen of its own; asserted by PHPUnit (LifecycleStatesKeeperTest)

- **GIVEN** no operation running inside `keepingStates()`
- **WHEN** an app asks `isKeepingStates()`
- **THEN** the answer SHALL be false and no create keeps its state because of the question
