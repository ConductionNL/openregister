# Tasks: lifecycle-move-off-the-edges

## 1. Build

- [x] 1.1 Off-edge marks (`LifecycleOffEdgeMarks::enter()` / `leave()` / `appFor()`, its own class: `LifecycleActionContext` is at its public-method limit); `LifecycleTransitionResolver::movesOffTheEdges()`; `LifecycleValidationListener` skips the transition and edges refusals while the mark is set, still refusing an empty state; unit tests.
  - Done 6 Dec 2026 (dossiq-1): Lifecycle + Listener unit 2162 OK; phpcs, phpstan clean; phpmd no new findings; `LifecycleOffEdgeMarks.php` mapped to Processes. Nothing sets a mark yet (1.2).
- [x] 1.2 `LifecycleOffEdgeMoveInterface` and `LifecycleOffEdgeMove` (D-2 checks, save of the lifecycle field only, inside the off-edge and the system marks, both released in `finally`); container binding; unit tests per refusal.
- [x] 1.3 The audit trail row of such a save carries `offEdge`, the app and the reason; unit test.
- [x] 1.4 Docs section in `docs/features/workflow-automation.md`.

  - Done 6 Dec 2026 (dossiq-1): 1.2 `LifecycleOffEdgeMoveInterface` (Kernel/Contracts/Compliance) bound to `LifecycleOffEdgeMove` in FlowWiring; refusals are `LifecycleOffEdgeRefusedException` (`lifecycle-off-edge-refused: <reason>`). 1.3 `LifecycleOffEdgeMarks` carries the reason; `AuditTrailMapper::markTransitionOrigin()` writes `offEdge: {offEdge, app, reason}`. 1.4 section "Moving an object off its transitions". `LifecycleOffEdgeMoveTest` 12 tests.

## 2. Verify

- [x] 2.1 Live on Nextcloud 34 + PostgreSQL 16: an object in the edges mode moves to a known state no edge reaches through the contract; an unknown state, the current state and an object without a lifecycle are refused; a plain save of the same move is still refused 422; the audit row names the app and the reason.
  - Done 6 Dec 2026 (dossiq-1), NC 34.0.6 + PostgreSQL 16, OR at this branch: an edges-mode object (definition a->b->c) in a moved to c through the contract (stored c); unknown state, current state, object without a lifecycle and empty reason refused `lifecycle-off-edge-refused`; a plain PUT of a->c 422 (No transition allows moving); the audit row carries `transitionAsSystem: {app: dossiq}` and `offEdge: {offEdge: true, app: dossiq, reason}`.
