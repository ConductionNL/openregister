# Tasks: a-plain-lifecycle-move-fires-the-transitioned-event

## 1. Build

- [x] 1.1 A post-save listener on `ObjectUpdatedEvent`: lifecycle field changed, not declared by `transition()`, exactly one matching transition, then dispatch `ObjectTransitionedEvent` (D-1, D-2, D-3); a throwing listener is logged, never rethrown (D-5); unit tests for each scenario.
- [x] 1.2 Actor and `automatic` as the engine sets them (D-4); unit test.
- [x] 1.3 Check that `runningAsSystem()` declares the action like `declaringAction()`; make it so if not, with a unit test.
  - Checked: the system path (`runningAsSystem()`) wraps `applyToSubject()`, whose save runs inside `declaringAction()`, so it declares already; provider mode declares nothing but has no `transitions`, so the listener matches nothing (`testALifecycleWithoutTransitionsFiresNothing`). No change needed.
- [x] 1.4 Docs: `docs/features/workflow-automation.md` says the event fires for plain saves too.

## 2. Verify

- [x] 2.1 Lifecycle unit suite green; phpcs, phpstan and phpmd clean on the changed files.
  - 6 December 2026: tests/Unit AppInfo, Architecture, Listener, Service/Lifecycle, Lifecycle, Event, Kernel, Contract, Service/Rules, Service/ObjectAction, BulkAction: 6340 tests, the only red `ComponentDependencyRulesTest::testNoComponentEdgeBeyondTheBaseline`, red on main before this change with none of its edges from these files. phpcs 0 errors, phpstan no errors, phpmd clean on the changed lib files.
- [x] 2.2 Live on NC 34 + PG 16: a `PUT` along an edge fires the event once (a test listener counts it), `transition()` fires it once, a save without a state change fires none.
  - 6 December 2026, NC 34.0.6, PG 16.15, this branch; a throwaway app appended every `ObjectTransitionedEvent` to a file. Static lifecycle `start` a to b, `finish` b to c. `PUT` with only the title changed: 200, 0 events. `PUT` a to b: 200, 1 event (`start`, a, b, admin, manual). `PUT` b to a: 422 `lifecycle-invalid-transition`, no event. `POST /transition` `finish`: 200, exactly 1 event (`finish`, b, c). With the counting listener throwing: `PUT` a to b 200, stored b, one ERROR "A listener threw on ObjectTransitionedEvent" in nextcloud.log. No DI or type errors in the log.
