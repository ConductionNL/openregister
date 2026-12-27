# flow-run-outcome-summary Specification

## ADDED Requirements

### Requirement: A run rolls up the outcomes of its steps (REQ-FESR-020)

A serialised flow run SHALL carry `summary: {outcomes, steps}`: `outcomes` sums the `report.outcomes` of
every step entry of the run log per outcome, and `steps` holds the same sums per node id with the node type.
A step that ran more than once is summed under its node id. A dry run's answer SHALL carry the same summary.
The run listing, which does not load the log, SHALL NOT carry `summary` or `mode`.

#### Scenario: a run is compared with a sync log

- **GIVEN** a run whose two write steps reported created, updated and unchanged counts
- **WHEN** the run is read
- **THEN** `summary.outcomes` holds the totals and `summary.steps` the counts per write step
- @e2e exclude no screen renders the summary yet; PHPUnit FlowWriteOutcomesTest::testARunSumsTheStepOutcomesInTotalAndPerStep

#### Scenario: a later step does not count an inherited write again

- **GIVEN** a write step whose items carry `_write`, followed by a step that passes those items on
- **WHEN** the flow is dry-run
- **THEN** the later step's outcomes leave out the `_write` records it inherited, so the summary counts each write once
- @e2e exclude PHPUnit FlowWriteOutcomesTest::testAnInheritedWriteIsNotCountedAgain

### Requirement: A sub-flow run names the run that called it (REQ-FESR-021)

A run queued by a sub-flow step SHALL record the calling run's uuid as its `parentRunUuid`, so a run can be
traced to its children. Any other run SHALL have no parent. Rolling the children's outcomes into the parent's
summary builds on this link.

#### Scenario: a child run is traceable to its parent

- **GIVEN** a run that calls a sub-flow
- **WHEN** the child run is queued
- **THEN** the child's `parentRunUuid` is the calling run's uuid
- @e2e exclude PHPUnit FlowRunRowTest::testASubFlowRunNamesItsParentRun

#### Scenario: a parent's summary counts what its children wrote

- **GIVEN** a sub-flow step that waits on its children, each of which writes objects
- **WHEN** the children finish
- **THEN** the sub-flow step's report carries the sum of the children's write outcomes, so the parent's summary rolls them up
- @e2e exclude PHPUnit SubFlowNodeTest::testAWaitedChildsOutcomesRollUpIntoTheStepsReport

