# flow-run-summary Specification

## Purpose
Per-flow run figures for a flow list, read in the datastore under the same
visibility rule as the run history.

## Requirements

### Requirement: The summary returns the newest run and a count per requested flow

`GET /api/flow-runs/summary` SHALL accept `flowIds` (comma separated or an
array, at most 200 honoured) and an optional `since` (ISO 8601, default seven
days ago). It SHALL return `{results: {flowId: {lastRun, runsSince}}, since}`
with an entry for EVERY requested flow, `lastRun: null` and `runsSince: 0`
for a flow without visible runs. `lastRun` SHALL carry only `uuid`, `status`,
`outcome`, `error`, `created` and `updated`, never the log or marking.

#### Scenario: a flow that never ran is still answered
- GIVEN flows A and B, where only A has runs
- WHEN the summary is read for A and B
- THEN B is present with `lastRun: null` and `runsSince: 0`
- @e2e exclude JSON shape of GET /api/flow-runs/summary (lastRun: null, runsSince: 0); OpenRegister's flows index states its columns without the run summary, so no screen here shows it; PHPUnit FlowRunMapperSummaryTest::testEveryRequestedFlowIsAnsweredAndNeverRunReadsAsNull

### Requirement: The summary is scoped like the run history

For a non-admin caller the summary SHALL count and return only runs the caller
triggered or runs of flows the caller owns, the same predicate the run history
applies. A caller without a session SHALL receive an empty result and no query
SHALL be issued.

#### Scenario: no session reads nothing
- GIVEN a request without a user session
- WHEN the summary is read
- THEN the results are empty and the mapper is not called
- @e2e exclude a request without a user session cannot come from a signed-in browser, and "the mapper is not called" is only observable on the mapper; PHPUnit FlowRunControllerTest::testTheSummaryReadsNothingWithoutASession and FlowRunSummaryReaderTest::testNoSessionCountsNothing

### Requirement: The run history narrows to several flows and a start moment

`GET /api/flow-runs` SHALL accept `flowIds` (any of these flows) and `since`
(created at or after). An unreadable `since` SHALL be refused with 400 on both
reads rather than ignored.

#### Scenario: an unreadable since is refused
- GIVEN `since=not-a-date`
- WHEN the summary or the history is read
- THEN the response is 400 naming the parameter
- @e2e exclude a 400 for a hand-typed since=not-a-date on GET /api/flow-runs/summary and /api/flow-runs; no screen sends a free-text since; PHPUnit FlowRunControllerTest::testAnUnreadableSinceIsRefusedOnTheSummaryAndTheHistory

### Requirement: The flow list carries the run summary on request

`GET /api/flows` SHALL accept `runSummarySince` (ISO 8601). When it parses, the
answer SHALL add `runSummary`, keyed by the id of every listed flow, equal to
what `GET /api/flow-runs/summary` answers for those flows and that moment for
the same caller (same scope, at most 200 flows), and `runSummarySince`, the
moment normalised to UTC. When it is absent, blank or does not parse, the
answer SHALL be the plain list with neither key.

#### Scenario: the list and the summary agree
- GIVEN flows A and B, where A ran three times today
- WHEN the list is read with `runSummarySince` set to today
- THEN `runSummary.A.runsSince` is 3, `runSummary.B` has `lastRun: null` and `runsSince: 0`
- AND it equals `GET /api/flow-runs/summary?flowIds=A,B&since=<today>`
- @e2e exclude equality of two API bodies (GET /api/flows?runSummarySince= and GET /api/flow-runs/summary); OpenRegister's flows index does not render the run summary columns; PHPUnit FlowControllerTest::testIndexCarriesTheRunSummaryOfTheListedFlowsWhenAsked and FlowRunSummaryReaderTest::testAnAdministratorCountsEveryRun

#### Scenario: an unreadable moment changes nothing
- WHEN the list is read with `runSummarySince=not-a-date`
- THEN the answer has `results`, `total`, `limit` and `offset` only
- @e2e exclude the key set of the GET /api/flows JSON body for a malformed runSummarySince no screen sends; PHPUnit FlowControllerTest::testIndexCarriesNoRunSummaryUnlessAReadableMomentIsAsked
