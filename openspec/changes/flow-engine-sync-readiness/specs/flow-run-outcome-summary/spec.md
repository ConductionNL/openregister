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
