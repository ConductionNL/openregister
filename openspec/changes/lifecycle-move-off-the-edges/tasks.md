# Tasks: lifecycle-move-off-the-edges

## 1. Build

- [ ] 1.1 `LifecycleActionContext::enterOffEdge()` / `leaveOffEdge()` / `offEdgeFor()`; `LifecycleValidationListener` skips the transition refusal while the mark is set; unit tests.
- [ ] 1.2 `LifecycleOffEdgeMoveInterface` and `LifecycleOffEdgeMove` (D-2 checks, save of the lifecycle field only, inside the off-edge and the system marks, both released in `finally`); container binding; unit tests per refusal.
- [ ] 1.3 The audit trail row of such a save carries `offEdge`, the app and the reason; unit test.
- [ ] 1.4 Docs section in `docs/features/workflow-automation.md`.

## 2. Verify

- [ ] 2.1 Live on Nextcloud 34 + PostgreSQL 16: an object in the edges mode moves to a known state no edge reaches through the contract; an unknown state, the current state and an object without a lifecycle are refused; a plain save of the same move is still refused 422; the audit row names the app and the reason.
