# Proposal: an object-follow step takes part in a dry run

## Why
A dry run (`dryRun: true`, flow-sync-dry-run) performs read-only nodes and asks writer nodes to simulate. The object-note step simulates since synced-notes (REQ-SYN-011). The object-follow step did not, so a dry run of a sync with a follow step either described it as "not simulated" or had no way to say which watchers would be added. Finding F12 of the integrations-as-flow-configuration programme (lane iafc-or-hygiene, Group C).

## What changes
- `ObjectFollowNode` implements `IFlowWriteSimulation`. `simulate()` runs the same checks as a run (the run may change the object, the follower is an enabled account who may read it, an existing follow) and writes nothing.
- Each item leaves with `_follow` as in a run, plus a `_write` record: `followed` -> `created`, `present` -> `unchanged`, `refused` -> `skipped` with its reason.

## Impact
- `lib/Service/Flow/Nodes/ObjectFollowNode.php`; no API, schema or migration change.
