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

### Requirement: The node form offers keepItems (REQ-SFK-002)

The sub-flow step's node form SHALL offer `keepItems` as a switch after "Run once per item", with a label and a help text that say the next steps get the step's own items instead of the flow's result. Its label and help SHALL be wrapped for translation like the form's other fields, and the Dutch backend catalogue SHALL translate every field of the form.

#### Scenario: The form shows the switch

- **GIVEN** the sub-flow node type
- **WHEN** its form fields are read
- **THEN** the fields are flowId, wait, fanOut and keepItems, and keepItems is a boolean with its label and help
- @e2e exclude the form is generic and rendered from the node's field list; covered by PHPUnit (SubFlowNodeTest)
