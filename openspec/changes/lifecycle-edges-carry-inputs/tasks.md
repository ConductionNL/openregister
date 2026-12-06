# Tasks: lifecycle-edges-carry-inputs

## 1. Build

- [x] 1.1 `inputs` added to `LifecycleEdgesValidator::EDGE_KEYS` and `LifecycleEdgesOptionsCheck::DEFAULTABLE_KEYS`; `defaults.inputs` that is not a list is reported `lifecycle-edges-malformed`.
- [x] 1.2 Unit tests: an edge's own inputs win over the default (`LifecycleEdgeListTest`), the engine publishes each edge's inputs in available actions (`TransitionEngineEdgesTest`), the check names `inputs` (`LifecycleEdgesOptionsCheckTest`). Lifecycle unit suite 733 OK.
- [x] 1.3 The edges table in `docs/features/workflow-automation.md` names `inputs`.

## 2. Verify

- [ ] 2.1 Live on Nextcloud 34 + PostgreSQL 16: an edge with a default input accepts a transition that carries it and stores the value; the same transition with an undeclared field is refused.
