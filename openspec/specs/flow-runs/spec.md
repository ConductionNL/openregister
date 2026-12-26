# flow-runs Specification

## Purpose
Runs that outlive the request that started them: persisted, suspendable, resumed with their own items and never executed twice.

## Requirements

### Requirement: A run outlives the request that started it (REQ-FR-001)

A flow run SHALL be persisted with its Petri-net marking, its item list, its
run-level context and its append-only log, so execution can stop and continue
across requests.

The marking SHALL be stored on the RUN, not on the subject: two runs over one
object hold two independent markings.

#### Scenario: The marking round-trips through the run

- **GIVEN** a marking of two places
- **WHEN** it is written and read back through the run's marking store
- **THEN** both places are returned
- @e2e exclude engine persistence: the Petri-net marking is a stored column no screen renders; PHPUnit FlowRunMarkingStoreDeltaTest::testASiblingsCommittedEffectSurvivesThisProcessesNextWrite and FlowRunMarkingStoreDeltaTest::testSyncCommittedReplacesTheViewWithTheLockedRead

### Requirement: A step can suspend a run (REQ-FR-002)

A step SHALL be able to pause the run by throwing `FlowSuspension`, optionally
naming when it becomes eligible to resume. The engine SHALL report status
`suspended`, which is NOT terminal.

Suspension SHALL be handled before the step's `onError` policy. A pause is not
a failure, and `onError: continue` would otherwise skip past a Wait — the
opposite of waiting.

The marking SHALL NOT advance past a suspended step: the run resumes on that
transition and re-enters the step that asked to wait.

#### Scenario: A suspended run stays where it was

- **GIVEN** a two-node flow whose step suspends
- **WHEN** the run executes
- **THEN** its status is `suspended` and `resumeAt` is set
- **AND** its marking still holds the place before the suspended step
- @e2e exclude engine-internal run state with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowRunServiceTest::testInATwoNodeFlowTheRunWaitsBeforeTheSuspendedStep (a two-node flow whose second step suspends: status suspended, resumeAt set, the first step ran once and the token waits on the suspended step's place), ::testAStepThatSuspendsLeavesTheRunResumable and ::testASuspendedRunKeepsItsPlaceInTheGraph

### Requirement: Resuming carries the run's own items (REQ-FR-003)

Resuming SHALL continue from the stored item list, not from a fresh seed of the
subject. Re-seeding would discard everything the earlier steps produced.

The run log SHALL accumulate across a suspension, so a resumed run's history is
the whole run.

`resumeAt` SHALL be cleared once the run is no longer suspended, or the
due-runs query would keep waking a finished run.

#### Scenario: Items survive the pause

- **GIVEN** a suspended run carrying items no re-seed could produce
- **WHEN** it resumes
- **THEN** the step receives exactly those items
- **AND** the run completes
- @e2e exclude the run's stored items are not rendered by any screen, and the GIVEN plants items no re-seed could produce directly on the run row; PHPUnit FlowRunServiceTest::testResumingCarriesTheStoredItemsRatherThanReseeding

### Requirement: A terminal run is never re-executed (REQ-FR-004)

Executing a run already in a terminal status SHALL be a no-op. Re-running it
would repeat every side effect it performed; retry SHALL create a new run.

An engine failure outside the walk SHALL leave the run `failed` with its error,
never `running` — a run left `running` looks claimed by a worker forever.

#### Scenario: A completed run does not run again

- **GIVEN** a run with status `completed`
- **WHEN** it is executed
- **THEN** no step is dispatched
- @e2e exclude a worker/engine guard on executePass for a terminal run; "no step is dispatched" is an absence only observable on the dispatcher; PHPUnit FlowRunServiceTest::testATerminalRunIsNeverReExecuted

#### Scenario: A malformed flow fails the run

- **GIVEN** a run against a flow with no nodes
- **WHEN** it is executed
- **THEN** the run's status is `failed` and its error is set
- @e2e exclude engine guard inside FlowRunService::executePass, reached by handing the pass a definition with no nodes; no screen passes the engine a raw definition; PHPUnit FlowRunServiceTest::testAMalformedFlowFailsTheRunRatherThanLeavingItRunning

### Requirement: Runs execute off the triggering request (REQ-FR-005)

A trigger SHALL queue a run and return without executing it. A background job
SHALL start queued runs, resume due ones, and prune terminal ones.

Only a run with a `resumeAt` SHALL be resumed on a timer. A run waiting on a
signal — a child run, a webhook — has no `resumeAt` and resuming it on a clock
would run it before what it waits for arrives.

Terminal runs SHALL be pruned after a configurable retention, defaulting to 30
days, with `0` disabling it. Runs are operational data and grow without bound.

#### Scenario: Queueing does not execute

- **GIVEN** a queued run
- **WHEN** the queue call returns
- **THEN** its status is `queued` and no step has been dispatched
- @e2e exclude covered by tests/Unit/Service/Flow/FlowRunServiceTest.php::testAQueuedRunIsNotExecuted (phpunit)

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
