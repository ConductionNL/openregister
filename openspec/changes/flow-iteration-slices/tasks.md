# Tasks: flow-iteration-slices

- [x] 1. `IterationSlice`: keep pass and cursor after every pass, suspend after `passesPerRun` passes or `maxSecondsPerRun` seconds. Verify: PHPUnit `IterateNodeSlicesTest::testASlicePausesTheRunAfterItsPasses`, `::testASliceEndsOnItsTimeLimit`.
- [x] 2. Resume from the kept page; every page once, in order. Verify: `IterateNodeSlicesTest::testEverySliceGoesOnFromThePageItKept`.
- [x] 3. A failed pass is retried from its page. Verify: `IterateNodeSlicesTest::testAFailedPassIsRetriedFromItsPage`.
- [x] 4. `collect: false`, opt in; a sliced step must not collect; positive bounds. Verify: `IterateNodeSlicesTest::testWithoutSlicingEveryPassRunsAndIsCollected`, `::testASlicedStepThatCollectsIsRefused`.
- [x] 5. Cursor pages read from the loop's input. Verify: `IterateNodeSlicesTest::testEveryCursorPageIsReadFromTheLoopsInput`.
- [x] 6. Progress in the run list, cancel endpoint. Verify: `FlowRunCancellationAndProgressTest`.
- [x] 7. Named counts: edit-fields `count`, run summary `counts`, sub-flow roll-up. Verify: `SetFieldsCountTest`, `FlowRunCancellationAndProgressTest::testTheSummaryAddsUpNamedCounts`.
- [x] 8. A waited sub-flow is written `running` and stays so between its steps. Verify: `FlowRunRowTest::testARunItsCallerHoldsIsWrittenRunning`, `FlowRunCommitTest::testARunItsCallerHoldsStaysRunningWhereItWouldBeQueued`.
- [x] 9. A suspended step's entry keeps its report. Verify: `FlowHopStopAndSuspendEntriesDirectTest::testSuspendedEntryKeepsWhatTheStepReported`.
- [x] 10. DB-backed proof: the Jira poll on 2,000 / 10,000 / 20,000 synthetic issues under memory_limit 512M keeps one flat peak per slice. Verify: the scratch runs in the PR body.
