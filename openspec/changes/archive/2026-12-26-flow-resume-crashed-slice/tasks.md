# Tasks

## 1. Declaration

- [x] 1.1 `IterationSliceConfig` reads `replaySafe` (boolean, default false); the repeat step's settings form and docs name it.

## 2. Recovery

- [x] 2.1 A recovery class next to `AbandonedFlowClaim` decides, from the flow's step config and the run's resume slot, whether an abandoned claim resumes: replay-safe sliced step, at least one finished slice, fewer than three crashes of the next slice.
- [x] 2.2 `FlowRunWorker::reapClaim` parks the stream (`suspended`, due now) and re-arms the run when it resumes; it records the crash count in the slot; it fails as today otherwise, and with the crash reason on the third crash.

## 3. Tests

- [x] 3.1 Unit tests for each scenario (crash costs one slice, not replay-safe, third crash).
- [x] 3.2 Diff check and touched suites green; `composer check:strict` once.
