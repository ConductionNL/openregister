# Delta: flow-stale-runs

## ADDED Requirements

### Requirement: A running run whose process is gone can be cancelled
`POST /api/flow-runs/{uuid}/cancel` SHALL stop a `running` run that nothing has touched for `flow_run_stale_minutes` (15 by default), recording that its process was gone. It SHALL refuse a running run touched within that window, and every running run when the setting is 0 or less.

#### Scenario: A test run that ran out of memory is cancelled
- GIVEN a run left `running` by a request that ran out of memory 16 minutes ago
- WHEN an operator cancels it
- THEN it is stopped and its error says nothing had touched it for over 15 minutes
- @e2e exclude {needs a process that died; PHPUnit FlowRunCancellationAndProgressTest::testARunningRunWhoseProcessIsGoneIsCancelled}

#### Scenario: A run that may still be walking is left alone
- GIVEN a running run touched 14 minutes ago
- WHEN an operator cancels it
- THEN cancel answers 409 and the run is unchanged
- @e2e exclude {timing rule; PHPUnit FlowRunCancellationAndProgressTest::testARunningRunTouchedRecentlyIsNotCancelled}
