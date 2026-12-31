# Delta: flow-run-outcome-summary

## ADDED Requirements

### Requirement: A dry run's summary counts what its sub-flows would write
A waited sub-flow step SHALL add each finished child run's write outcomes to the outcomes its
step report already holds, so the children of every pass of a repeat step add up in that step's
report. In a dry run, a simulated step that reported outcomes itself SHALL keep them; only a step
that reported none SHALL be counted from the write records its own output items gained. The
parent run's summary SHALL therefore count every write its descendants would make.

#### Scenario: A paged poll's dry run counts its children
- GIVEN a poll whose repeat step reads a source one page at a time and hands each record of a page to a waited sub-flow with `keepItems`
- WHEN the poll runs as a dry run
- THEN the repeat step's outcomes and the parent's summary equal the sum of the outcomes the child runs recorded
- @e2e exclude {engine behaviour with no screen of its own; PHPUnit SubFlowRunOutcomesTest::testTheChildrenOfEveryPassAddUp and FlowWriteSimulatorTest::testAStepThatReportedItsOwnOutcomesKeepsThem}

#### Scenario: A writer without its own outcomes is still counted
- GIVEN a simulated writer that reports no outcomes
- WHEN it runs in a dry run
- THEN its outcomes are counted from the write records its output items gained
- @e2e exclude {asserted by PHPUnit FlowWriteSimulatorTest::testASimulatedWriteCountsOnlyTheNodesOwnRecordsAndReportsThem}
