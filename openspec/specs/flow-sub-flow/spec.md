# flow-sub-flow Specification

## Purpose
Running one flow as a step of another, with the sub-flow's failure reaching the parent and recursion bounded.

## Requirements

### Requirement: A flow can run another flow as a step (REQ-SF-001)

OpenRegister SHALL provide a built-in `openregister.sub-flow` node that runs a
named flow as one step. With `wait` (the default) it SHALL run the named flow
seeded with the step's items and return the sub-flow's output items. Without
`wait` it SHALL queue the named flow against the run's subject and pass the
step's items through unchanged. A sub-flow step naming no flow SHALL be refused
at save time.

#### Scenario: A waited sub-flow returns its result

- **GIVEN** a flow whose step runs sub-flow "child" with wait on
- **WHEN** the step executes
- **THEN** "child" runs seeded with the step's items
- **AND** its output items become the step's output
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/SubFlowNodeTest.php::testWaitRunsTheSubFlowAndReturnsItsItems (phpunit)

#### Scenario: A fired sub-flow does not feed back

- **GIVEN** a sub-flow step with wait off
- **WHEN** the step executes
- **THEN** the named flow is queued
- **AND** the step's input items pass through unchanged
- @e2e exclude {a flow node with no screen of its own; asserted by phpunit:Service\Flow\Nodes\SubFlowNodeTest::testFireAndForgetQueuesAndPassesItemsThrough (wait off queues the named flow once, never executes it inline, and returns the input items unchanged)}

### Requirement: A waited sub-flow's failure reaches the parent (REQ-SF-002)

A waited sub-run that does not complete cleanly SHALL raise, so the parent
step's `onError` policy decides the outcome — a sub-flow failure is handled
exactly as an inline step's failure.

#### Scenario: A failed sub-run raises

- **GIVEN** a waited sub-flow that ends failed
- **WHEN** its result is read
- **THEN** the sub-flow step raises
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes\SubFlowNodeTest::testAWaitedSubRunThatDidNotCompleteRaises

### Requirement: A flow cannot recurse without bound (REQ-SF-003)

A sub-flow already among the flow ids the run is inside SHALL be refused, and
sub-flow nesting SHALL be capped at a fixed depth. Both are step failures, not
process failures.

#### Scenario: A flow cannot call itself round a cycle

- **GIVEN** a run already inside flow "A"
- **WHEN** a step tries to run sub-flow "A"
- **THEN** the step is refused
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/SubFlowNodeTest.php::testAFlowCannotCallItself (phpunit)

#### Scenario: Nesting past the ceiling is refused

- **GIVEN** sub-flows nested to the depth ceiling
- **WHEN** one more sub-flow is entered
- **THEN** the step is refused
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/SubFlowNodeTest.php::testNestingTooDeepIsRefused (phpunit)

8080 (palette registration + DI graph); no user-facing page of its own yet

### Requirement: A waited sub-flow can keep its own items (REQ-SFK-001)

A sub-flow step MAY set `keepItems` to true. With `wait` (the default) and `keepItems`, the step SHALL run the sub-flow as it does without the option (once, or once per item with `fanOut`), SHALL fail when a child run does not complete, and SHALL then hand on its own input items instead of the sub-flow's output items. Without `keepItems`, or with a value other than true, the step SHALL hand on the sub-flow's output items.

#### Scenario: A fanned-out upsert hands on one item per record

- **GIVEN** a sub-flow step with `fanOut` and `keepItems`, and two input records whose children each return two items
- **WHEN** the step runs
- **THEN** both children run, and the step hands on the two input records
- @e2e exclude engine behaviour without a screen of its own; covered by PHPUnit (SubFlowNodeTest)

#### Scenario: A failed child still fails the step

- **GIVEN** a sub-flow step with `keepItems` whose child run fails
- **WHEN** the step runs
- **THEN** the step fails
- @e2e exclude engine behaviour without a screen of its own; covered by PHPUnit (SubFlowNodeTest)

### Requirement: The node form offers keepItems (REQ-SFK-002)

The sub-flow step's node form SHALL offer `keepItems` as a switch after "Run once per item", with a label and a help text that say the next steps get the step's own items instead of the flow's result. Its label and help SHALL be wrapped for translation like the form's other fields, and the Dutch backend catalogue SHALL translate every field of the form.

#### Scenario: The form shows the switch

- **GIVEN** the sub-flow node type
- **WHEN** its form fields are read
- **THEN** the fields are flowId, wait, fanOut and keepItems, and keepItems is a boolean with its label and help
- @e2e exclude the form is generic and rendered from the node's field list; covered by PHPUnit (SubFlowNodeTest)
