# Proposal: the run list stays light, and a run whose process died can be cancelled

## Why
Found on cloud on 25 December, after a Jira dry run in a test request ran out of memory:
- `GET /api/flow-runs?limit=25&offset=0` answered 500. Without a flow filter the list read whole runs, log and context included. A backfill's child runs each carry a whole issue in their log, so 25 of them exhausted the memory limit. The `flowIds` list already read light rows for the same reason.
- The run whose process died stayed `running`. The stale reaper fails such a run only after the runtime budget plus grace (65 minutes by default), and cancel refused it with 409 because it only took queued and suspended runs.

## What changes
- Every run list except one flow's history (`flowId`) reads light rows: no log, no context, with the outcome and, while suspended, the progress. One flow's history keeps whole runs, because its overview reads their logs.
- Cancel also stops a `running` run that nothing has touched for `flow_run_stale_minutes` (15 by default; 0 or less turns this off). A walk writes its run at every step it commits, and a sliced step pauses within `maxSecondsPerRun` (600 s by default), so a live run is touched well inside that window. The run's error says it was cancelled because its process was gone.

## Not changed
The worker's stale reaper keeps its own window (runtime budget plus grace). A walk does not check whether its run was cancelled under it, which is why cancel waits for the stale window.
