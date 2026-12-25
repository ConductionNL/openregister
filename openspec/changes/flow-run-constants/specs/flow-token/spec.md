# Delta: flow-token

## ADDED Requirements

### Requirement: A step can keep a field once per run as a run constant
A step MAY declare `runConstants` beside `type`, a list of field names it produces. After the step
the engine SHALL keep each declared field in the run's token under `runConstants`, taken from the
first item that carries it, and SHALL take that field off every item whose value is exactly the
kept value. Before every later step, in the run and in every sub-flow it seeds, the engine SHALL
lay the run's constants under each item the step receives; a field the item holds itself SHALL
win. A `runConstants` that is not a list of non-empty field names SHALL be refused when the flow
is saved.

#### Scenario: A later step reads a constant
- GIVEN a step that produces `settings` and declares `runConstants: ["settings"]`
- WHEN a later step runs
- THEN each of its items carries `settings`, and the run's stored items do not
- @e2e exclude {engine behaviour with no screen of its own; PHPUnit FlowRunConstantsTest::testAWalkLaysTheConstantUnderEveryLaterStep}

#### Scenario: A sub-flow reads its parent's constants
- GIVEN a run whose token holds the constant `settings`
- WHEN it fans its items out to a waited sub-flow
- THEN the child's steps read `settings`, its seed items do not carry it, and the outcomes are those of a run that carried `settings` on every item
- @e2e exclude {engine behaviour with no screen of its own; PHPUnit FlowRunConstantsMemoryTest::testRunConstantsKeepTheOutcomesAndShrinkTheRows}

#### Scenario: An item's own field wins
- GIVEN a constant `settings` and an item that holds a different `settings`
- WHEN a step runs
- THEN the step sees the item's own value, and the item keeps it
- @e2e exclude {engine behaviour with no screen of its own; PHPUnit FlowRunConstantsTest::testAStepSeesTheConstantsItsRecordLacks}

#### Scenario: A malformed declaration is refused
- GIVEN a step whose `runConstants` is a string, an object or a list holding a non-name
- WHEN the flow is saved
- THEN the save is refused with the reason `step-run-constants-invalid`
- @e2e exclude {save-time validation, asserted by PHPUnit FlowRunConstantsTest::testAMalformedDeclarationIsRefused}
