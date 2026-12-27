# Tasks: flow-run-list-and-gone-runs

- [x] 1. A run list without one flow's filter reads light rows. Verify: PHPUnit `FlowRunControllerTest::testTheListOfEveryFlowsRunsServesLightRows`, `::testOneFlowsHistoryKeepsWholeRuns`.
- [x] 2. Cancel stops a running run untouched for the stale window, and leaves one touched recently, or any running run when the window is off. Verify: PHPUnit `FlowRunCancellationAndProgressTest::testARunningRunWhoseProcessIsGoneIsCancelled`, `::testARunningRunTouchedRecentlyIsNotCancelled`.
