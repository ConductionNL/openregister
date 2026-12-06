# Tasks: a-plain-lifecycle-move-fires-the-transitioned-event

## 1. Build

- [x] 1.1 A post-save listener on `ObjectUpdatedEvent`: lifecycle field changed, not declared by `transition()`, exactly one matching transition, then dispatch `ObjectTransitionedEvent` (D-1, D-2, D-3); a throwing listener is logged, never rethrown (D-5); unit tests for each scenario.
- [x] 1.2 Actor and `automatic` as the engine sets them (D-4); unit test.
- [x] 1.3 Check that `runningAsSystem()` declares the action like `declaringAction()`; make it so if not, with a unit test.
  - Checked: the system path (`runningAsSystem()`) wraps `applyToSubject()`, whose save runs inside `declaringAction()`, so it declares already; provider mode declares nothing but has no `transitions`, so the listener matches nothing (`testALifecycleWithoutTransitionsFiresNothing`). No change needed.
- [x] 1.4 Docs: `docs/features/workflow-automation.md` says the event fires for plain saves too.

## 2. Verify

- [ ] 2.1 Lifecycle unit suite green; phpcs, phpstan and phpmd clean on the changed files.
- [ ] 2.2 Live on NC 34 + PG 16: a `PUT` along an edge fires the event once (a test listener counts it), `transition()` fires it once, a save without a state change fires none.
