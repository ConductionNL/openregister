# flow-execution-mode Specification

## Purpose
Whether a flow runs inside the request that triggered it or is queued as a background job. A flow declares its mode, an async flow is queued and a sync flow runs inline. Created by the change `openregister-flow-executionmode-and-token`; holds three requirements.

## Requirements

### Requirement: Flows declare an execution mode

A flow SHALL declare an `executionMode` of either `async` or `sync`, and a flow
that does not declare one MUST be treated as `async`.

The property is part of the flow document exposed by the resolver contract, so
every flow store — the OR-native store and any app-contributed `IFlowResolver` —
carries it without a second mechanism.

#### Scenario: A flow without an execution mode keeps today's behaviour

- **WHEN** a flow with no `executionMode` property is triggered
- **THEN** the run is queued
- **AND** the triggering call returns without executing it
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowTriggerExecutionModeTest::testAFlowWithoutAModeIsOnlyQueued

#### Scenario: An invalid execution mode falls back to async

- **WHEN** a flow declares an `executionMode` that is neither `async` nor `sync`
- **THEN** the run is queued rather than refused
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowTriggerExecutionModeTest::testAnInvalidModeFallsBackToQueueing

### Requirement: An async flow queues

An `async` flow SHALL be queued by the trigger and left for the run worker to
drain, which is the default and the behaviour of every flow before this change.

#### Scenario: An async flow is not executed inline

- **WHEN** an `async` flow is triggered
- **THEN** a run is persisted with status `queued`
- **AND** the flow's steps have not been dispatched when the trigger returns
- @e2e exclude {a trigger with no screen of its own; asserted by phpunit:Service\Flow\FlowTriggerExecutionModeTest::testAnAsyncFlowIsOnlyQueued (an async flow's run is queued and counted while executePass is never called) and phpunit:Service\Flow\FlowRunServiceTest::testAQueuedRunIsNotExecuted (a queued run is persisted with status queued and nothing of it runs)}

### Requirement: A sync flow executes inline

A `sync` flow SHALL be executed within the triggering call, so that its effects
are complete before the call that triggered it returns.

The run is still persisted first and then executed, so a synchronously-executed
run is indistinguishable from a drained one afterwards and the existing history,
retry and resume tooling applies unchanged.

#### Scenario: A sync flow completes before the trigger returns

- **WHEN** a `sync` flow is triggered
- **THEN** its steps are dispatched during the triggering call
- **AND** the persisted run has reached a terminal status when the trigger returns
- @e2e exclude trigger dispatch with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowTriggerExecutionModeTest::testASyncFlowIsExecutedInline (the run's pass executes during fire(); seen red with the inline run removed)

#### Scenario: A failing sync flow does not unwind the caller

- **WHEN** a `sync` flow is triggered and one of its steps throws
- **THEN** the trigger records the failure on the run
- **AND** the triggering call is not interrupted
- @e2e exclude trigger dispatch with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowTriggerExecutionModeTest::testAThrowingSyncFlowDoesNotEscapeTheTrigger (a throwing step does not escape fire() and the run still counts; seen red with the inline run unguarded)

#### Scenario: A suspended sync flow defers to the worker

- **WHEN** a `sync` flow suspends part-way through
- **THEN** the triggering call returns without waiting for the suspension to elapse
- **AND** the run is resumed later by the run worker
- @e2e exclude trigger dispatch with no screen of its own; asserted by phpunit:Service\Flow\FlowTriggerExecutionModeTest::testASuspendedSyncFlowReturnsAndLeavesTheRunForTheWorker (one inline pass, the trigger returns within a second without waiting for the suspension, and the suspended run is not run again); the worker's later resume is the run worker's, not driven here
