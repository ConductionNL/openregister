# Tasks: flow-schedule-next-run-read

- [x] 1.1 `FlowScheduleService::nextRuns()`: next run per enabled scheduled flow,
      same baseline and timezone rule as the firing path, no writes.
- [x] 1.2 Unit tests: `FlowScheduleServiceTest::testTheNextRunIsReadWithoutFiringOrRecording`,
      `testTheNextRunHonoursTheTriggerTimezone`, `testNoFlowStoreReadsNoNextRuns`.
