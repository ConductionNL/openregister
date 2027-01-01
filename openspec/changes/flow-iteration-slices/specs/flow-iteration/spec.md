# Delta: flow-iteration

## ADDED Requirements

### Requirement: A repeat step can run in slices across processes
A repeat step MAY declare `passesPerRun` and `maxSecondsPerRun` (positive whole numbers; the seconds
default to 600 once either is set). Such a step SHALL keep, after every completed pass, the next
pass and the next page cursor in its resume slot, and SHALL suspend the run with `resumeAt` now
once a slice has run `passesPerRun` passes or `maxSecondsPerRun` seconds, whichever comes first. On
resume it SHALL go on from the kept pass and cursor. A pass that fails SHALL leave the slot at the
last completed pass. A sliced step SHALL declare `collect: false`; a save that slices a collecting
step SHALL be refused.

#### Scenario: A backfill goes on in a new process from the page it reached
- GIVEN a repeat step paging by cursor with `passesPerRun: 2` over six pages
- WHEN the run is resumed after each suspension
- THEN it suspends twice, reads each page exactly once and in order, and completes in the third slice
- @e2e exclude {engine behaviour with no screen of its own; PHPUnit IterateNodeSlicesTest::testEverySliceGoesOnFromThePageItKept}

#### Scenario: A failed pass is retried from its page
- GIVEN a sliced repeat step whose body fails on the fourth page
- WHEN the step runs again against the same resume state
- THEN it starts at the fourth page
- @e2e exclude {PHPUnit IterateNodeSlicesTest::testAFailedPassIsRetriedFromItsPage}

### Requirement: A repeat step can return its input instead of collecting
A repeat step with `collect: false` SHALL return the items that entered it and SHALL keep nothing
of what its passes produced. Without `collect` it SHALL collect, as before.

#### Scenario: A long loop keeps nothing per pass
- GIVEN a repeat step with `collect: false`
- WHEN its passes produce items
- THEN the step's output is the items that entered it
- @e2e exclude {PHPUnit IterateNodeSlicesTest::testEverySliceGoesOnFromThePageItKept}

### Requirement: Every cursor page is read from the loop's input
A repeat step paging by cursor SHALL seed its source with the items that entered the loop on every
pass, so the source renders the same query on every page.

#### Scenario: A later page is read with the same settings
- GIVEN a repeat step paging by cursor whose input carries `settings`
- WHEN it reads six pages
- THEN the source sees `settings` on every page
- @e2e exclude {PHPUnit IterateNodeSlicesTest::testEveryCursorPageIsReadFromTheLoopsInput}

### Requirement: A suspended run shows its progress and can be cancelled
A suspended run's list row SHALL carry `progress`: per sliced step, the passes done, the cursor and
the slices used. `POST /api/flow-runs/{uuid}/cancel` SHALL stop a queued or suspended run, record who
cancelled it, clear its `resumeAt` and publish its end; for any other status it SHALL answer 409.

#### Scenario: An operator cancels a paused backfill
- GIVEN a run suspended between slices
- WHEN an operator who may run the flow cancels it
- THEN it is stopped with "Cancelled by <user>." and is not resumed
- @e2e exclude {PHPUnit FlowRunCancellationAndProgressTest::testASuspendedRunIsCancelled}

### Requirement: A run its caller walks belongs to its caller until it ends
A waited sub-flow run, and a test run its request walks, SHALL be written `running` and SHALL not read `queued` between its steps, so
the flow worker never walks it beside the caller that walks it. A fire-and-forget sub-flow run SHALL
be queued for the worker, as before.

#### Scenario: The worker runs while a backfill fans out
- GIVEN the flow worker runs every few seconds while a run fans records out to waited sub-flows
- WHEN a child is between two of its steps
- THEN the worker does not take it up, and every child runs its steps once
- @e2e exclude {PHPUnit FlowRunRowTest::testARunItsCallerHoldsIsWrittenRunning and FlowRunCommitTest::testARunItsCallerHoldsStaysRunningWhereItWouldBeQueued; the scratch runs in the PR}

### Requirement: A suspended step's log entry keeps its report
The log entry of a step that suspends SHALL carry what the step reported before it suspended.

#### Scenario: A slice's outcomes reach the summary
- GIVEN a repeat step that reported write outcomes and then paused between slices
- WHEN the run completes
- THEN the run summary counts the outcomes of every slice
- @e2e exclude {PHPUnit FlowHopStopAndSuspendEntriesDirectTest::testSuspendedEntryKeepsWhatTheStepReported}
