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

### Requirement: A finished run keeps a bounded sample of its place items (REQ-FRLS-001)

When a run reaches a terminal status (completed, stopped, dead letter, failed), the system MUST store at most five items per place in its `placeItems`, the first ones, in the same `place => items` shape. A run that is not terminal MUST keep every item, because it resumes from them. A run whose places already hold five items or fewer MUST NOT be rewritten.

#### Scenario: A large finished run is cut to the sample
- GIVEN a run with 10,000 items on each of two places
- WHEN it is persisted with status `completed`
- THEN each place holds its first five items
- AND the place names are unchanged
- @e2e exclude {a write-time rule (FlowRunMapper compacts on persist), no screen of its own; asserted by phpunit:Db\FlowRun\FlowRunTerminalPlaceItemsTest::testATerminalRunWithTenThousandItemsPerPlaceKeepsTheFirstSample}

#### Scenario: A suspended run keeps every item
- GIVEN a run with 20 items on a place
- WHEN it is persisted with status `suspended`
- THEN the place still holds all 20 items
- @e2e exclude {a write-time rule, no screen of its own; asserted by phpunit:Db\FlowRun\FlowRunTerminalPlaceItemsTest::testALiveRunKeepsEveryItemBecauseItMustResume}

#### Scenario: An old row still reads
- GIVEN a finished run stored before this change, with a keyed list or a scalar on a place
- WHEN it is persisted again
- THEN it is sampled without an error
- @e2e exclude {a write-time rule, no screen of its own; asserted by phpunit:Db\FlowRun\FlowRunTerminalPlaceItemsTest::testAnOldRowWithKeyedOrScalarBucketsStillCompacts}

### Requirement: A run read serves its items as a count and a bounded sample (REQ-FRLS-002)

`GET /api/flow-runs/{uuid}` MUST serve the run's `items` as its first five items, with `itemCount` holding the exact number and `itemsTruncated` true when items were left out, and each place in `placeItems` cut to its first five. `?items=full` MUST serve every stored item (a finished top-level run stores only its sample, see below). The read MUST NOT change the stored run.

#### Scenario: A large run is read
- GIVEN a run with 10,000 items
- WHEN it is read without `items=full`
- THEN `items` holds the first five, `itemCount` is 10,000 and `itemsTruncated` is true
- @e2e exclude {an API read with no screen of its own; asserted by phpunit:Controller\FlowRunControllerTest::testARunIsReadAsASampleAndWholeOnDemand and Db\FlowRun\FlowRunSampledJsonTest::testALargeRunIsServedAsAnExactCountAndTheFirstFive}

#### Scenario: A full read on demand
- GIVEN the same run
- WHEN it is read with `items=full`
- THEN `items` holds all 10,000
- @e2e exclude {an API read with no screen of its own; asserted by phpunit:Controller\FlowRunControllerTest::testARunIsReadAsASampleAndWholeOnDemand}

### Requirement: The run page shows a run's items as a count and a paged sample (REQ-FRLS-003)

The run page MUST show a run's items from the sampled read: the exact `itemCount`, the sample a page of ten at a time, and the sample of each place that holds items. It MUST NOT ask for `items=full`, so a run of thousands of items opens as fast as a small one. A run read that carries no `itemCount` (an older server) MUST be counted by its items.

#### Scenario: A large run on the run page
- GIVEN a run read with 12 sampled items, `itemCount` 10,000 and `itemsTruncated` true
- WHEN the items tab is opened
- THEN it says 12 of 10,000 items are shown, lists the first ten, and the next page lists the other two

#### Scenario: A run that kept no items
- GIVEN a run read with no items and no place holding items
- WHEN the items tab is opened
- THEN it says the run kept no items

### Requirement: A debug run keeps more items, up to its own cap (REQ-FRLS-004)

A run whose context sets `debugItems` to a whole number above five MUST keep that many items per place when it reaches a terminal status, and never more than 1,000. A run without it, or with any other value, MUST keep the five-item sample. Nothing sets `debugItems` by default.

#### Scenario: A debug run keeps what it asked for
- GIVEN a run with context `debugItems: 50` and 10,000 items on a place
- WHEN it is persisted with status `completed`
- THEN the place holds its first 50 items
- @e2e exclude {a write-time rule, no screen of its own; asserted by phpunit:Db\FlowRun\FlowRunTerminalPlaceItemsTest::testADebugRunKeepsWhatItAskedFor}

#### Scenario: A debug request is capped
- GIVEN a run with context `debugItems: 100000` and 2,000 items on a place
- WHEN it is persisted with status `completed`
- THEN the place holds its first 1,000 items
- @e2e exclude {a write-time rule, no screen of its own; asserted by phpunit:Db\FlowRun\FlowRunTerminalPlaceItemsTest::testADebugRequestIsCapped}

#### Scenario: A malformed request falls back to the sample
- GIVEN a run with context `debugItems: "all"`
- WHEN it is persisted with status `completed`
- THEN each place holds its first five items
- @e2e exclude {a write-time rule, no screen of its own; asserted by phpunit:Db\FlowRun\FlowRunTerminalPlaceItemsTest::testAMalformedDebugRequestFallsBackToTheSample}

#### Scenario: A debug run is read with its larger sample
- GIVEN a run with context `debugItems: 50` and 200 items
- WHEN it is read through `GET /api/flow-runs/{uuid}`
- THEN `items` and each place in `placeItems` hold the first 50 items
- AND `itemCount` is 200 and `itemsTruncated` is true
- @e2e exclude {an API read with no screen of its own; asserted by phpunit:Db\FlowRun\FlowRunSampledJsonTest::testADebugRunIsServedWithTheSampleItAskedFor}

#### Scenario: A flow asks for debug items for every run
- GIVEN a flow whose `limits` set `debugItems: 50`
- WHEN a run of it is queued without its own `debugItems`
- THEN the run's context holds `debugItems: 50`
- AND a run queued with `debugItems: 7` keeps 7
- @e2e exclude {run queueing with no screen of its own; asserted by phpunit:Service\Flow\FlowRunDebugItemsTest::testTheFlowsRequestReachesTheContext and Service\Flow\FlowRunDebugItemsTest::testARunsOwnRequestWins}

### Requirement: A step report keeps the reason of every failed write (REQ-FRLS-005)

A run log keeps only a sample of a step's items, so the reason a failed write carries under `_write` can be
cut from it. An object-write step's report SHALL therefore hold, under `failures`, one entry per failed
write: the item's position, the object's uuid when known, and the reason, cut to 500 characters. No failure
SHALL be dropped, whatever the step's item count or `itemOutcomes`. A step without failures carries no
`failures` key.

#### Scenario: Every failed write keeps its reason
- GIVEN an object-write step under `onError: continue` whose second and third items are refused
- WHEN the step runs
- THEN its report's `failures` holds two entries, at items 1 and 2, each with the refusal's message
- AND a message longer than 500 characters is cut to 500 and marked as cut
- @e2e exclude engine-internal report; PHPUnit ObjectWriteNodeSyncTest::testTheReportKeepsTheReasonOfEveryFailedWrite

### Requirement: A step trace keeps each sampled item under a byte cap (REQ-FRLS-006)

A step's trace entry (`input` and `output` in the run's `log`) samples at most five items. Each sampled item MUST also be bounded in bytes: an item whose JSON is larger than 16,384 bytes MUST be replaced in the trace by `{json: {_logTruncated: true, bytes: <its size>, preview: <its first 1,024 bytes, cut on a character boundary>}}`. An item at or under the cap MUST be kept exactly. The sample's `count` and `truncated` MUST stay exact, and the run MUST hand the whole item on to the next step: only the trace is bounded.

#### Scenario: A fetched page is traced as a marker
- GIVEN a step whose input and output are one item holding a page of 1,000 records of about 1 KB each
- WHEN the step's trace entry is written
- THEN `input.items[0]` and `output.items[0]` are markers with `_logTruncated: true` and the item's byte size
- AND `input.count` and `output.count` are 1
- AND the entry takes less than 32 KB
- @e2e exclude engine-internal trace entry; asserted by phpunit:Service\Flow\FlowWalkHopEntriesTest::testAPageSizedItemIsTracedAsAMarker

#### Scenario: A normal item is traced whole
- GIVEN a step whose items are each under 16 KB
- WHEN its trace entry is written
- THEN the sampled items are the first five items, unchanged
- @e2e exclude engine-internal trace entry; asserted by phpunit:Service\Flow\FlowLogItemCapTest::testTheTraceSamplesTheFirstFiveSmallItemsUnchanged (eight small items trace as the first five, unchanged, with the true count of eight)

### Requirement: A finished top-level run stores a bounded sample of its final items (REQ-FRLS-007)

When a run without a parent run and not triggered by a webhook is written with a terminal status, its stored `items` MUST be its first five items (or its `debugItems`, up to 1,000), and its stored context MUST hold the exact number of items under `_itemCount`, tagged with the run's uuid. The run the caller holds MUST keep every item, so a waiting parent and a webhook response read them whole. A child run and a webhook run MUST store their items whole. A run read MUST serve `itemCount` from `_itemCount` when it is tagged with the run's own uuid, and count the stored items otherwise, so a retry that copies the context does not inherit the count.

#### Scenario: A large finished run is stored small and read with its exact count
- GIVEN a top-level run that finishes with 10,000 items
- WHEN it is written
- THEN the stored row holds the first five items and `_itemCount` 10,000
- AND the caller's run still holds 10,000 items
- AND `GET /api/flow-runs/{uuid}` serves `itemCount` 10,000 and `itemsTruncated` true
- @e2e exclude covered by tests/Unit/Db/FlowRun/FlowRunTerminalItemsTest.php::testAFinishedTopLevelRunStoresTheFirstFiveAndTheExactCount (phpunit; the stored row holds five items and `_itemCount` 10,000, the caller keeps all 10,000) and tests/Unit/Controller/FlowRunControllerTest.php::testARunIsReadAsASampleAndWholeOnDemand (phpunit; the read serves `itemCount` 10,000 and `itemsTruncated` true)

#### Scenario: A child run is stored whole
- GIVEN a run with a parent run that finishes with 20 items
- WHEN it is written
- THEN the stored row holds all 20 items
- @e2e exclude engine-internal storage rule; asserted by phpunit:Db\FlowRun\FlowRunTerminalItemsTest::testAFinishedChildRunStoresAllItsItems (a finished child run keeps all 20 items and carries no `_itemCount`)
