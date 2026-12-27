# Tasks

- [x] 1. Catch `FlowLifecycleRefused` in `FlowScheduleService::tryFire()` and report it per flow like `FlowDeadEnd`.
- [x] 2. Wrap each candidate in `fireDueFlows()` so no exception from one flow ends the tick.
- [x] 3. Warn in the save answer of an enabled scheduled flow without a published version (warn, not auto-publish; see proposal).
- [x] 4. Unit tests per scenario (`FlowScheduleRefusalsGoldenTest`, `FlowControllerTest`).
