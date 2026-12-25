# Delta: flow-tooling

## ADDED Requirements

### Requirement: Only one flow's run history serves whole runs
`GET /api/flow-runs` SHALL serve light rows (no log, no context; with the outcome and, for a suspended run, its progress) unless it is filtered to exactly one flow with `flowId`. One flow's history SHALL keep whole runs.

#### Scenario: The list of every flow's runs survives a backfill's child runs
- GIVEN an instance whose newest runs are a backfill's child runs, each with a whole record in its log
- WHEN `GET /api/flow-runs?limit=25&offset=0` is read
- THEN it answers 200 with light rows that hold no log and no context
- @e2e exclude {response shape of an API list; PHPUnit FlowRunControllerTest::testTheListOfEveryFlowsRunsServesLightRows}
