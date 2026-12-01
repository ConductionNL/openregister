# Proposal: flow-schedule-next-run-read

## Why

A leaf app that hands its own schedule to a mirror flow (hermiq's
`schedules-onto-engine-triggers`, task 3.3) still shows its users a "next run".
Today it can only compute that itself, from its own cadence, so the screen and
the engine keep two clocks that drift apart (a trigger timezone, a fire that
landed late, a save that moved the baseline). The scheduler already knows the
answer; it just has no public way to say it.

## What Changes

- `FlowScheduleService::nextRuns(DateTimeInterface $now)`: the next run of every
  enabled scheduled flow, keyed by flow uuid, computed by the same rule
  `fireDueFlows()` decides by (last fire, else last save, else `$now`; read in
  the trigger's timezone).
- The read is side-effect free: it never records a baseline or a fire and never
  queues a run, so a display cannot move the clock.
- The worker interface stays as it is (only `fireDueFlows()`); callers resolve
  the concrete service and guard on the method existing.

## Impact

- `lib/Service/Flow/FlowScheduleService.php`, its unit test.
- Spec `flow-scheduled-trigger`: REQ-SCH-005 added.
