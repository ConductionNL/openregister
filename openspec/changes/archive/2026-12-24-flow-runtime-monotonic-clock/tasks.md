# Tasks: flow-runtime-monotonic-clock

- [x] 1. `FlowRunGuardClock::now()` returns monotonic seconds (`hrtime`).
- [x] 2. `FlowRunService::guardFor()` and `FlowRunGuard::elapsed()` use it.
- [x] 3. Test a simulated wall-clock jump, forward and backward (`FlowRunGuardClockJumpTest`).
