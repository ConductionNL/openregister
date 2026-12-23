---
kind: code
---

# Proposal: flow-runtime-monotonic-clock

## Summary

A flow run's maximum runtime is measured on a monotonic clock, so a system clock that jumps while the run walks no longer fails a run that is well within its budget.

## Why

`FlowRunGuard::elapsed()` subtracted two `microtime(true)` readings. A Tempo settle batch failed with "exceeded its maximum runtime of 3600 seconds (8,307.5 elapsed)" because the system clock jumped about 2 h 17 min mid-run (a WSL time resync), not because the run was slow. The clock starts per pass in `FlowRunService::guardFor()`, so queue time was already not counted.

## What changes

- `FlowRunGuardClock::now()` reads `hrtime(true)` in seconds; `FlowRunService::guardFor()` starts the clock with it and `FlowRunGuard::elapsed()` subtracts from it.
- Step durations and step timestamps (`FlowHop`, `FlowSubStep`, `FlowNodeHop`) are unchanged: they render times of day.

## Impact

No stored data changes. A run started before the upgrade is guarded by the new code only on its next pass, which starts its own clock.
