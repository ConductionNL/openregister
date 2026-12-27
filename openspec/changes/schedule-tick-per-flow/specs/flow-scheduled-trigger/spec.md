## ADDED Requirements

### Requirement: One scheduled flow that cannot run does not stop the others (REQ-SCH-006)

The scheduler SHALL decide and report every due flow on its own. A flow that is refused because it has no published version SHALL be skipped and reported with one warning naming the flow and the reason, and its last fire SHALL NOT be recorded, so it fires on the first tick after a version is published. Any other exception thrown while one due flow is queued SHALL be logged against that flow, and the scheduler SHALL go on with the next flow; no single flow ends the tick.

#### Scenario: An unpublished flow does not stop the others
- **GIVEN** two enabled scheduled flows that are due, the first with no published version
- **WHEN** the schedule worker ticks
- **THEN** the second flow is queued
- **AND** the first is reported once, with its reason `no-published-version`
- @e2e exclude {the schedule worker is a background job that CI cannot tick from a browser. PHPUnit FlowScheduleRefusalsGoldenTest::testAnUnpublishedFlowIsSkippedAndReported}

#### Scenario: Any refusal of one flow stays with that flow
- **GIVEN** a due flow whose queueing throws any exception
- **WHEN** the schedule worker ticks
- **THEN** the exception is logged against that flow
- **AND** the loop goes on with the next flow
- @e2e exclude {the schedule worker is a background job that CI cannot tick from a browser. PHPUnit FlowScheduleRefusalsGoldenTest::testAnUnexpectedFailureStaysWithItsFlow}

### Requirement: Enabling an unpublished scheduled flow says it will not fire (REQ-SCH-007)

Saving a flow that is enabled, on the `schedule` trigger and without a published version SHALL succeed and SHALL add a warning with reason `no-published-version` to the response's `warnings`, saying the flow will not fire until a version is published. Enabling SHALL NOT publish a version: enabling answers "may it run", publishing answers "which graph".

#### Scenario: Enabling an unpublished scheduled flow says it will not fire
- **GIVEN** a scheduled flow with only a draft version
- **WHEN** it is enabled through the API or the editor
- **THEN** the answer is 200 with the flow
- **AND** its `warnings` say it will not fire until a version is published
- @e2e exclude {an API answer with no screen of its own; PHPUnit FlowControllerTest::testEnablingAnUnpublishedScheduledFlowWarnsItWillNotFire and ::testAPublishedScheduledFlowGetsNoUnpublishedWarning}
