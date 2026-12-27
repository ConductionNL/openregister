# Proposal: one scheduled flow that cannot run does not stop the others

## Why
On cloud.conduction.nl (2.2.0-beta.10, 25 Dec 2026) an integriq flow was enabled through `PUT /api/flows/{id}` while it had no published version. `FlowScheduleService::tryFire()` caught `FlowUnattributed`, `DelegationRefused` and `FlowDeadEnd`, but not `FlowLifecycleRefused` (`no-published-version`). That refusal escaped the loop in `fireDueFlows()`, `FlowScheduleWorker` logged "Schedule tick failed" and every flow after the unpublished one did not fire, for about 25 minutes, until the flows were published. Enabling the draft-only flow answered 200 and gave no hint it would never fire. Issue: ConductionNL/openregister#17098.

## What changes
- `tryFire()` catches `FlowLifecycleRefused` and reports it per flow with one warning carrying the flow and the refusal's `reason`, the way a dead end is reported. The flow's last-fire marker is not advanced, so it fires on the first tick after a version is published.
- `fireDueFlows()` wraps each candidate: any other `Throwable` from one candidate is logged at error level against that flow and the loop goes on with the next one. A failure no longer ends the tick.
- Saving a flow (`POST /api/flows`, `PUT /api/flows/{id}`, which the editor also uses) that is enabled, on the `schedule` trigger and has no published version answers with an extra entry in the existing `warnings` list: reason `no-published-version`, telling it will not fire until a version is published.

## Decision: warn, do not auto-publish
Enabling stays separate from publishing. The codebase states it as a rule (`FlowService::adopt()`, `FlowAdoption`): publishing answers "which graph", adoption "whose identity", enabling "may it run". Auto-publishing on enable would put an unreviewed draft live as a side effect of a checkbox, and publishing has its own refusals (dead end, blocking findings) that an enable request could not report cleanly. The save already returns `warnings` alongside the flow, so the editor and API clients get the answer without a new field.

## Impact
`lib/Service/Flow/FlowScheduleService.php`, `lib/Controller/FlowController.php`. No schema or route change; the response gains at most one more `warnings` entry. `FlowScheduleRefusalsGoldenTest::testAnUnexpectedFailurePropagates` pinned the old behaviour and is replaced by a test of the new one.
