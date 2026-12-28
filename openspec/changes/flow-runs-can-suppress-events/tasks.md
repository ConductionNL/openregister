# Tasks

- [x] `QuietWrites` scope, `QuietAwareEvent` on the object events, stamped when the event is made
- [x] `FlowRunEvents`: trigger config and run context, carried on the token; seeded by `FlowRunService`
- [x] `RegistryStepDispatcher` runs a suppressing run's steps inside the scope
- [x] Preflight accepts `suppressEvents` on a trigger step
- [x] Deferred object events carry `quiet`; `DeferredObjectEventJob` re-dispatches inside the scope
- [x] Notification, activity, webhook and flow-trigger listeners skip quiet events
- [x] PHPUnit: QuietWritesTest, FlowRunEventsTest, QuietEventListenersTest, DeferredObjectEventJobQuietTest, FlowNodePreflightBranchesTest
