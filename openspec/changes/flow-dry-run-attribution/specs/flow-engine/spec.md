## ADDED Requirements

### Requirement: A dry run acts as the user who started it

A dry run MUST carry the signed-in caller as `triggeredBy` in its run context, whether it walks an example payload or a stored object, so that a step which refuses an unattributed run is previewed as it would run for that user. With nobody signed in, the context MUST carry no `triggeredBy`, and no other identity is used as a fallback.

#### Scenario: A dry run with an example payload is attributed to the caller
- GIVEN a flow whose second step is `openconnector.apply-mapping`
- WHEN a signed-in user posts `{"payload": {}}` to `POST /api/flows/{id}/dry-run`
- THEN the run context carries `triggeredBy` set to that user
- AND the step is previewed instead of refused with "this flow run is unattributed"

#### Scenario: A dry run against an object is attributed the same way
- GIVEN the same flow and a stored object
- WHEN the user dry-runs the flow against that object
- THEN the context carries the same `triggeredBy`
