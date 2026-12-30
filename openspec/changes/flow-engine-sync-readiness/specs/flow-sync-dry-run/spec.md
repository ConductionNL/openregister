# flow-sync-dry-run Specification

## ADDED Requirements

### Requirement: A dry run performs the steps that only read (REQ-FESR-001)

A node MAY declare `IFlowReadOnly`: it reads (an HTTP GET to a source, a register read) and writes nothing.
A dry run SHALL perform every step whose node declares `IFlowSideEffectFree` or `IFlowReadOnly`, so a dry run
of a sync reads its source and the stored objects. When the dry run wraps the run's own dispatcher, a
performed step SHALL go through that dispatcher, so it runs with the run's guard and acting identity.
`openregister.object-read` SHALL declare `IFlowReadOnly`.

#### Scenario: a read-only step is performed

- **GIVEN** a flow whose first step is a node that declares `IFlowReadOnly`
- **WHEN** the flow is dry-run
- **THEN** that step is executed and its output items reach the next step
- @e2e exclude engine-internal dispatch with no screen of its own; PHPUnit PreviewStepDispatcherSyncTest::testAReadOnlyStepIsPerformed and testAPerformedStepGoesThroughTheRunsOwnDispatcher

### Requirement: A dry run simulates the writing steps (REQ-FESR-002)

A writer in any app MAY implement `OCA\OpenRegister\Service\Flow\IFlowWriteSimulation::simulate()`. A dry run SHALL call it instead of executing the
step: the writer decides, per item, what it would write and returns the items with `_write.outcome`. Nothing
SHALL be written. The step's outcome counts SHALL be reported as the step's `outcomes` and in the step's
preview. A writer that cannot decide (for example a payload dry run without an acting identity) SHALL be
described as before, with the reason under `notSimulated`.

object-write SHALL implement it: it builds the payload, looks up the match as the run's owner and applies
`keep` and `compare`, so an item reports `created`, `updated`, `unchanged`, `deleted`, `skipped` or `failed`.

#### Scenario: a read then write flow gives would-create, would-update and unchanged

- **GIVEN** a flow that reads three source records and upserts them with `compare: semantic`, where one record is new, one changed and one equal to its stored object
- **WHEN** the flow is dry-run
- **THEN** the source is read, nothing is written, and the write step reports one `created`, one `updated` and one `unchanged`
- @e2e exclude needs a source and a register; PHPUnit ObjectWriteNodeSyncTest::testADryRunOfAReadThenWriteFlowReadsTheSourceAndCountsWouldCreateUpdateUnchanged

#### Scenario: a writer that cannot decide is described

- **GIVEN** a simulated writer that throws
- **WHEN** the flow is dry-run
- **THEN** the step is described, not performed, and the preview carries the reason
- @e2e exclude PHPUnit PreviewStepDispatcherSyncTest::testAWriterThatCannotDecideIsDescribedInstead

#### Scenario: outcomes of a step inside a loop body reach the preview summary

- **GIVEN** a flow whose `openregister.iterate` step has a body with a writing step (a sub-flow or an object write)
- **WHEN** a signed-in user posts to `POST /api/flows/{id}/dry-run`
- **THEN** `summary.outcomes` holds the counts the body's writing steps would have, added over every pass, and `summary.steps` lists them under the loop step's node id
- @e2e exclude PHPUnit PreviewStepDispatcherSyncTest::testWritersInsideALoopBodyAreCountedOnTheLoopStep

#### Scenario: top-level writers are counted as before

- **GIVEN** a flow whose writing step is at the top level
- **WHEN** the user dry-runs it
- **THEN** the summary is the same as before: the step's own counts, and nothing added by a loop
- @e2e exclude PHPUnit PreviewStepDispatcherSyncTest::testWritersInsideALoopBodyAreCountedOnTheLoopStep

#### Scenario: a sub-flow step runs its child as a dry run

- **GIVEN** a flow with a sub-flow step
- **WHEN** the flow is dry-run
- **THEN** the sub-flow step runs its child flow, the child run carries the dry-run mode, so it reads and simulates its own writes, and the child's output becomes the step's output
- @e2e exclude PHPUnit SubFlowNodeTest::testADryRunSimulatesASubFlowByRunningItsChildAsADryRun

### Requirement: A dry run is a stored, inspectable run (REQ-FESR-003)

`POST /api/flow-runs/test` SHALL accept `dryRun: true`. The run SHALL be queued and stored like any test run,
with `context.mode = dry-run`, and SHALL dispatch through `PreviewStepDispatcher`. Its serialised form SHALL
carry `mode: dry-run`. A dry run SHALL NOT persist flow state (cursors, slots), so the run after it starts
where the dry run did.

#### Scenario: a dry run is stored with its mode

- **WHEN** a flow is test-run with `dryRun: true`
- **THEN** the stored run's `mode` is `dry-run` and its log holds the simulated steps' outcomes
- @e2e exclude POST /api/flow-runs/test is called by no screen with dryRun; PHPUnit FlowWriteOutcomesTest::testTheRunJsonCarriesItsModeAndSummaryButTheListingDoesNot

#### Scenario: a passed-through step is marked not performed

- **GIVEN** a stored dry run with a step that is neither performed nor simulated
- **WHEN** the run's log is read
- **THEN** that step's entry carries `report.performed: false`, so it is not mistaken for a step that ran
- @e2e exclude PHPUnit PreviewStepDispatcherSyncTest::testADescribedStepIsMarkedNotPerformedOnItsLogEntry

### Requirement: A node reads one dry-run flag (REQ-FESR-004)

Every dry run, stored or on a payload or object, SHALL carry `mode: dry-run` in its run context, and so in
every `FlowNodeCall::$context`. A node in any app SHALL read it through `FlowRunMode::isDryRun($context)`. The
older `dryRun: true` key, which a payload dry run still sets, SHALL be read as the same flag.

#### Scenario: a node asks whether it runs in a dry run

- **GIVEN** a node performed in a payload dry run, and the same node in a stored dry run
- **WHEN** each calls `FlowRunMode::isDryRun()` on its call context
- **THEN** both answer true, and a real run answers false
- @e2e exclude engine-internal context flag; PHPUnit FlowWriteOutcomesTest::testOneDryRunFlagIsReadFromEveryDryRunContext

### Requirement: A test run runs the draft (REQ-FESR-005)

An interactive test run, and so a dry run, SHALL judge and run the draft graph its author is editing, also
when the flow has a published version; it is unpinned and walks the draft it was started with. Every other
trigger keeps running the published version. This narrows flow-definition-versioning's "a test run of a
published flow still pins to it", which tested something other than what is about to be published.

#### Scenario: a dry run of a published flow runs the edited draft

- **GIVEN** a flow with a published version and a draft that differs from it
- **WHEN** the author starts a test or dry run
- **THEN** the run walks the draft, and its dead-end check judges the draft
- @e2e exclude PHPUnit FlowVersionPinningTest::testATestRunOfAPublishedFlowRunsTheDraft and FlowRunVersionPinGoldenTest


### Requirement: A simulated write is validated like the real write (REQ-FESR-022)

A dry run's simulated create or update SHALL be validated as the real save validates it: when the target
schema has hard validation, the data the save would store (the payload, merged over the matched object
unless the step replaces) is checked against the schema. A write the real save would refuse SHALL be
reported as `failed` with the validation message, never as would-create or would-update.
A simulated create that sets the lifecycle field to a state a new object may not start in (not the
declared static `initial`, not one of `createStates`) SHALL likewise be `failed`, with the message the
real create gives, unless the step imports lifecycle states. A dynamic `initial` is resolved only by the
real write and is not judged here.
A simulated draft write (`@self.status: draft`, or an update of a stored draft that does not leave it)
SHALL be validated whatever the hard-validation flag, with every `required` entry excused, as the real save
validates a draft.

#### Scenario: a would-create that breaks the schema is a failed item

- **GIVEN** a schema with hard validation and a step whose payload breaks it
- **WHEN** the step runs in a dry run
- **THEN** the item's `_write.outcome` is `failed` and its `error` holds the validation message
- @e2e exclude engine-internal simulation; PHPUnit ObjectWriteSimulatedValidationTest

#### Scenario: a would-create in a state a new object may not start in is a failed item

- **GIVEN** a lifecycle with `initial: open` and `createStates: [draft]`, and a step without `lifecycle: import`
- **WHEN** a dry run would create an object with `status: closed`
- **THEN** the item is `failed` with `A new object starts in "open"; "closed" cannot be set when it is created.`
- @e2e exclude engine-internal simulation; PHPUnit ObjectWriteNodeSyncTest::testSimulateRefusesACreateInAStateANewObjectMayNotStartIn

#### Scenario: a would-create draft is validated with its required fields excused

- **GIVEN** a schema without hard validation that requires `title`, and a step that creates a draft without a title
- **WHEN** a dry run simulates it
- **THEN** it is validated with `title` excused, and an item that is not a draft is not validated
- @e2e exclude engine-internal simulation; PHPUnit ObjectWriteNodeSyncTest::testSimulateValidatesADraftWithItsRequiredFieldsExcusedAsTheRealSaveDoes
