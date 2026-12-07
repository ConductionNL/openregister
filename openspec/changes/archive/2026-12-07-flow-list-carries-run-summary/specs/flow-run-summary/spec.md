## ADDED Requirements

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

#### Scenario: an unreadable moment changes nothing
- WHEN the list is read with `runSummarySince=not-a-date`
- THEN the answer has `results`, `total`, `limit` and `offset` only
