# Delta: object-lifecycle

## ADDED Requirements

### Requirement: An import moves a state together with the fields that pick its lifecycle
When an import write moves an object to a state its transitions do not reach, the state SHALL be
judged by the lifecycle of the object as the write leaves it: the payload's fields that pick the
lifecycle's edges (the properties `edges.match` reads and the `edges.pin` property) laid over the
stored fields. The move SHALL save those fields together with the state.

#### Scenario: A case imported as another case type
- GIVEN a stored case of case type A in A's first state
- WHEN an import writes it as case type B in B's first state
- THEN the state is judged by B's workflow template and saved together with case type B
- @e2e exclude {engine behaviour with no screen of its own; PHPUnit LifecycleOffEdgeMoveTest::testAStateIsJudgedByTheCaseTypeItMovesWith}

#### Scenario: A move without changed edge fields is unchanged
- GIVEN an import that changes only the state
- WHEN the state is moved
- THEN it is judged and saved as before
- @e2e exclude {PHPUnit ObjectWriteLifecycleImportTest::testANewStateMovesTheStoredObjectOffTheEdgesFirst}
