# Tasks: dry-run-sub-flow-outcomes

- [x] 1. `SubFlowRun` adds each child's outcomes to the step report's current outcomes. Verify: PHPUnit `SubFlowRunOutcomesTest::testTheChildrenOfEveryPassAddUp`.
- [x] 2. `FlowWriteSimulator` keeps outcomes a step reported itself. Verify: PHPUnit `FlowWriteSimulatorTest::testAStepThatReportedItsOwnOutcomesKeepsThem`.
- [x] 3. `FlowStepReport::value()`. Verify: `SubFlowRunOutcomesTest::testAReportAnswersWhatItHoldsUntilItIsTaken`.
- [x] 4. A DB-backed dry run of a paged poll over 500 synthetic records shows at the parent the outcomes its 1,000 child runs recorded (created 498, updated 2, kept 2, skipped 500, unchanged 6). Verify: the scratch run in the PR body.
