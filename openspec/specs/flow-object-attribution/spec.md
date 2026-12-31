# flow-object-attribution Specification

## Purpose

Defines what a flow run records about the objects it touches. A run already records what it DID, step by step; this capability makes it record what it did it TO, so an object can name the run and node that changed it and a run can list everything it changed.

## Requirements

### Requirement: Every object write caused by a flow run is attributed to that run, node and step @e2e exclude write-path attribution asserted by AuditTrailMapper + dispatcher integration tests; no user-facing surface performs the write

While a flow run is executing a step, every audit-trail row produced by any write SHALL carry the executing run's uuid, the node id, and the step sequence number. The attribution SHALL be ambient — derived from the executing run rather than passed by the writing code — so that a write performed by code with no knowledge of flows, including another app called into by a node, is attributed identically to a write performed by the node itself.

A row written outside any flow run SHALL carry no attribution: the three values SHALL be absent, and absence SHALL be distinguishable from a run whose identifiers are empty strings.

#### Scenario: A node's own write is attributed
- **WHEN** a flow run executes a node that writes an object
- **THEN** the resulting audit-trail row names the run uuid, that node's id, and that step's sequence number
- @e2e exclude engine and audit logic with no screen of its own; asserted by phpunit:Service\Flow\FlowEngineAttributionTest::testEachStepSeesItsOwnFrame and phpunit:Db\AuditFlowAttributionTest::testAnExecutingStepIsStampedOntoTheRow

#### Scenario: A write made by another app during the step is attributed
- **WHEN** a node calls into another app, and that app writes an object during the step
- **THEN** the resulting audit-trail row carries the same run, node and step as the node's own writes
- **AND** the writing app is not required to know it is running inside a flow
- @e2e exclude covered by tests/Unit/Db/AuditTrailEntryFlowAttributionTest.php::testAToolInvocationDuringARunIsAttributed and ::testARetentionEntryWrittenDuringARunIsAttributed (phpunit; an app's tool invocation and a retention entry, written by callers that pass no run, carry the step's run, node and step)

#### Scenario: A write outside any run is unattributed
- **WHEN** an object is written by a user action, an import, or a background job with no flow run executing
- **THEN** the resulting audit-trail row has no run, node or step value
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Db\AuditFlowAttributionTest::testARowWrittenOutsideAnyRunIsUnattributed

#### Scenario: Attribution does not survive the step that established it
- **WHEN** a flow run finishes, fails, or suspends
- **AND** any object is subsequently written in the same process
- **THEN** that write is unattributed
- **AND** this holds when the step ended by throwing, not only when it ended normally
- @e2e exclude engine and audit logic with no screen of its own; asserted by phpunit:Service\Flow\FlowEngineAttributionTest::testNothingIsAttributedAfterASuccessfulRun, ::testAThrowingStepStillClearsItsFrame and ::testASuspendedRunClearsItsFrame, with phpunit:Db\AuditFlowAttributionTest::testARowWrittenOutsideAnyRunIsUnattributed

#### Scenario: Two runs writing the same object are separately attributed
- **WHEN** two different flow runs each write the same object
- **THEN** each write produces its own audit-trail row naming its own run and node
- **AND** neither row's attribution is overwritten by the other
- @e2e exclude engine and audit logic with no screen of its own; asserted by phpunit:Db\AuditFlowAttributionTest::testTwoRunsWritingTheSameObjectAreSeparatelyAttributed and phpunit:Service\Flow\FlowEngineAttributionTest::testASecondRunIsNotAttributedToTheFirst

### Requirement: A run reports the objects it touched, grouped by node

The system SHALL expose the objects a run touched, addressed by run uuid, grouped by the node that touched each. Each entry SHALL name the object, the action performed on it, the node, and the step sequence, so a reader can reconstruct the order in which the run changed things.

The response SHALL be scoped by the same visibility rule that governs reading the run itself. A caller who may not read a run SHALL NOT learn what it touched.

#### Scenario: A completed run lists what it changed
- **WHEN** a caller who may read a run requests the objects it touched
- **THEN** the response lists every object the run wrote, grouped by node, in step order
- @e2e exclude {a run read API asserted in unit tests; asserted by phpunit:Controller\FlowRunObjectsGoldenTest::testTheTouchedObjectsAreGroupedPerNodeInStepOrder (200 for a reader of the run; every written object grouped per node, nodes in step order)}

#### Scenario: A run that touched nothing returns an empty result
- **WHEN** a run completed without writing any object
- **THEN** the response is an empty collection and not an error
- @e2e exclude {a run read API asserted in unit tests; asserted by phpunit:Controller\FlowRunObjectsEdgesTest::testARunThatWroteNothingIsAnEmptyListNotAnError (200 with nodes [])}

#### Scenario: Visibility is not widened by the new surface
- **WHEN** a caller who may NOT read a run requests the objects it touched
- **THEN** the request is refused
- **AND** the refusal does not reveal whether the run exists or what it touched
- @e2e exclude {a run read API asserted in unit tests; asserted by phpunit:Controller\FlowRunObjectsGoldenTest::testAnInvisibleRunIsNotFoundBeforeTheAuditIsRead (404 No such run, the audit trail is never read)}

#### Scenario: A suspended run reports what it has touched so far
- **WHEN** a run is suspended awaiting a signal
- **THEN** the objects touched by the steps already executed are reported
- **AND** the result is not withheld until the run completes
- @e2e exclude covered by tests/Unit/Controller/FlowRunObjectsEdgesTest.php::testASuspendedRunReportsWhatItTouchedSoFar (phpunit)

### Requirement: An object reports the flow runs that touched it

The audit-trail query SHALL accept a run uuid as a filter, and audit-trail records SHALL expose their run, node and step values to readers permitted to read them. Reading the history of a single object SHALL therefore answer which run and which node caused each change, without a separate lookup.

#### Scenario: An object's history names the responsible node
- **WHEN** an object's audit history is read after a flow run changed it
- **THEN** each row caused by the run names that run, the node, and the step
- @e2e exclude audit read logic with no screen of its own; asserted by phpunit:Db\AuditTrailFlowRunFilterTest::testAnObjectsHistoryNamesTheRunNodeAndStepOfEachChange

#### Scenario: Filtering by run returns only that run's writes
- **WHEN** the audit trail is queried filtered by a run uuid
- **THEN** only rows attributed to that run are returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\AuditTrailFlowRunFilterTest::testFilteringByRunReturnsOnlyThatRunsRows

#### Scenario: Attribution is visible only to readers of the row
- **WHEN** a caller reads an audit-trail record they are permitted to read
- **THEN** the run, node and step values are present
- **AND** no attribution is disclosed for records the caller may not read
- @e2e exclude an API answer with no screen of its own; asserted by phpunit:Controller\AuditTrailObjectHistoryForReadersTest::testAReaderSeesTheRunNodeAndStepOfAnEntry (a reader gets the run, node and step) and ::testAUserWhoMayNotReadTheObjectGets404AndNoEntryIsRead (a caller who may not read gets 404 and no entry is read)

### Requirement: Attribution outlives the run record but never claims more than it knows

The attribution SHALL be stored as a plain identifier stamp rather than a referential link, so that pruning a run under retention does not alter, delete, or invalidate the audit rows it caused. A stamp naming a run that no longer exists SHALL remain readable as a historical fact.

#### Scenario: Pruning a run leaves its attribution intact
- **WHEN** flow-run retention deletes a run and its steps
- **THEN** audit rows attributed to that run keep their run, node and step values
- **AND** the hash chain over those rows still verifies
- @e2e exclude audit read logic with no screen of its own; asserted by phpunit:Db\AuditTrailFlowRunFilterTest::testAPrunedRunsRowsStillReadWithTheirStamp and phpunit:Service\AuditHashFlowAttributionTest::testAFreshV2ChainVerifiesEndToEnd

#### Scenario: A dangling run reference reads as history, not as an error
- **WHEN** an object's history names a run that has since been pruned
- **THEN** the reader is shown the recorded identifiers
- **AND** the response does not fail because the run cannot be resolved
- @e2e exclude {an audit read asserted in unit tests; asserted by phpunit:Db\AuditTrailFlowRunFilterTest::testAPrunedRunsRowsStillReadWithTheirStamp (rows of a run that no longer exists read with their flowRun, flowNode and flowStep; no lookup of the run)}
