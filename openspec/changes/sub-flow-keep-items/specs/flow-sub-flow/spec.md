## ADDED Requirements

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
