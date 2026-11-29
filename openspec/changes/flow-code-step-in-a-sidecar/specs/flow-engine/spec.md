# flow-engine

## ADDED Requirements

### Requirement: A code step runs authored JavaScript outside Nextcloud

The engine SHALL offer a node `openregister.code` that runs authored
JavaScript on the step's items in the `flow-code-runner` ExApp and never in
the Nextcloud process. The node SHALL enforce its `timeoutMs` and `memoryMb`
limits, capped by the instance ceiling, and SHALL give the code network access
only to the hosts listed in `egress`.

#### Scenario: a developer reshapes items with a code step

- **GIVEN** an administrator with `flow.code` and an instance with `flow-code-runner` installed
- **WHEN** the administrator publishes a flow with an `openregister.code` step in `perItem` mode whose source upper-cases `json.naam`, and runs it on two items
- **THEN** the step returns two items with `naam` upper-cased
- **AND** the run trace for the step records the source, its hash, the items in and the items out
- @e2e exclude {specified only; task 3.1 adds tests/e2e/ci/flow-code-step.spec.ts}

#### Scenario: code that runs too long is stopped

- **GIVEN** the same flow with `timeoutMs: 1000` and a source that loops forever
- **WHEN** the flow runs
- **THEN** the step fails with a timeout after about one second and the edge's `onError` policy decides what happens next
- @e2e exclude {specified only; covered by the runner test in task 1.1 and the node test in task 2.2}

#### Scenario: code cannot reach an undeclared host

- **GIVEN** a code step with an empty `egress` list whose source calls `fetch("https://example.org")`
- **WHEN** the flow runs
- **THEN** the step fails with a message that network access is not declared, and no request leaves the runner
- @e2e exclude {specified only; covered by the runner test in task 1.1}

### Requirement: Without the runner the code step is hidden and refused

The node catalogue SHALL NOT offer `openregister.code` when the runner does
not answer its health check. Publishing or running a flow that contains the
node without the runner SHALL be refused with a message naming
`flow-code-runner`. Adding or changing a code step SHALL require the
`flow.code` right.

#### Scenario: an instance without the runner

- **GIVEN** an instance without `flow-code-runner`
- **WHEN** a maker opens the node catalogue through `GET /api/flow/node-catalog`
- **THEN** `openregister.code` is not listed
- **AND** publishing an imported flow that contains it is refused naming `flow-code-runner`
- @e2e exclude {API contract; covered by the preflight unit test in task 2.3}

#### Scenario: a maker without the right cannot add code

- **GIVEN** a maker with `flow.edit` but without `flow.code`
- **WHEN** the maker saves a flow that adds an `openregister.code` step through `PUT /api/flows/{id}`
- **THEN** the save is refused with 403 naming `flow.code`
- @e2e exclude {API contract; covered by FlowControllerTest in task 2.4}

### Requirement: A maker tries a code step on sample items

OpenRegister SHALL offer `POST /api/flow-code/test`, which runs authored code
once in the runner on sample items the caller posts, outside any flow, and
answers with the items the code returned and the runner's log lines. It SHALL
apply the code node's own validation and the instance ceilings, SHALL give the
code no egress, and SHALL NOT store a run or write anything. It SHALL require
the `flow.code` right, answer 503 naming `flow-code-runner` when the runner is
absent, and answer 422 with the runner's log lines when the code fails. A leaf
app composing a code step (buildiq's script step) tests a script through this
route before it is saved into a flow.

#### Scenario: a maker tries a script before saving it

- **GIVEN** a maker holding `flow.code` and a running `flow-code-runner`
- **WHEN** the maker posts code that upper-cases `postcode` with the sample item `{"postcode": "1234ab"}`
- **THEN** the answer is 200 with the item `{"postcode": "1234AB"}` and the runner's log lines
- **AND** no flow run is stored
- @e2e exclude {API contract; covered by FlowCodeTestControllerTest in task 2.5; the live proof is task 3.1}

#### Scenario: a caller without the right or without the runner

- **GIVEN** a caller without `flow.code`, or an instance without `flow-code-runner`
- **WHEN** they post code to `POST /api/flow-code/test`
- **THEN** the answer is 403 naming `flow.code`, or 503 naming `flow-code-runner`, and nothing runs
- @e2e exclude {API contract; covered by FlowCodeTestControllerTest in task 2.5}
