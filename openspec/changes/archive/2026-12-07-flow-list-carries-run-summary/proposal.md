# The flow list carries its run summary

## Why
Every flow list page (CnFlowsPage, the `flows` and `flowRuns` index sources of
nextcloud-vue) reads `GET /api/flows` and then, chained because it needs the
ids, `GET /api/flow-runs/summary`. The chained read is the page's last request,
so it sits on the page's critical path (ADR-124 speed budget).

## What changes
- `GET /api/flows` accepts `runSummarySince` (ISO 8601). With a readable moment
  the answer adds `runSummary` (per listed flow: `lastRun` and `runsSince`, the
  same read and the same visibility scope as `GET /api/flow-runs/summary`) and
  the normalised `runSummarySince`. Without it, or unreadable, the answer is
  unchanged.
- nextcloud-vue's flow store asks for it and skips the chained summary read
  when the list carried it; an OpenRegister without the parameter answers the
  plain list and the summary is read as before.

## Impact
- `lib/Controller/FlowController.php` (index), new `lib/Service/Flow/FlowRunSummaryReader.php`.
- No change to `GET /api/flow-runs/summary`.
