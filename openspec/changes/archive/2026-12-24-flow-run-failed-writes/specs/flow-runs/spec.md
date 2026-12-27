## ADDED Requirements

### Requirement: A run end names its failed writes (REQ-FRFW-001)

When a flow run reaches a terminal status, the `FlowRunTerminalEvent` SHALL carry the number of item writes that failed in the run (`getFailedWrites()`), summed over every write step in its log, a waited sub-flow's reported writes included. A run without failed writes SHALL carry 0. A consumer that advances an incremental cursor when a run completes SHOULD NOT advance it when this count is above zero.

#### Scenario: A completed run with a failed write names it

- **GIVEN** a run whose object-write step wrote one item and failed one
- **WHEN** the run is persisted as completed
- **THEN** its terminal event has status `completed` and one failed write
- @e2e exclude engine behaviour without a screen of its own; covered by PHPUnit (FlowRunFailedWritesTest, TaskSideMappersTest)

#### Scenario: A run without write steps names none

- **GIVEN** a run whose log has no write report
- **WHEN** the run is persisted as completed
- **THEN** its terminal event has zero failed writes
- @e2e exclude engine behaviour without a screen of its own; covered by PHPUnit (FlowRunFailedWritesTest)
