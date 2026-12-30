# Tasks

## 1. Declaration
- [x] 1.1 Schema save accepts `firesAt` on a transition and refuses an unknown or non-date property, `firesAt` with `autoWhen`, and `firesAt` in graph or provider mode (`LifecycleTransitionOptionsValidator`, `LifecycleAnnotationCheck`), with unit tests

## 2. Timers
- [x] 2.1 `FlowTimerFactory` accepts an enforcing outcome with legal effect `none` when the origin is `lifecycle`; the API arm path cannot set that origin; unit tests
- [x] 2.2 `FlowTimerService::applyOutcome()` applies `transition:<name>` to an `object` subject through `TransitionEngine::transitionAsSystem()` (via `LifecycleTimerOutcome`), logging a refusal and leaving the object; unit tests

## 3. Reconciler
- [x] 3.1 `LifecycleScheduleReconciler` arms, supersedes or cancels the object's lifecycle timers after every save (design D-2); unit tests per row of the table

## 4. Documentation
- [x] 4.1 Register authoring docs (`docs/features/workflow-automation.md`) describe `firesAt` with the conference-round example
