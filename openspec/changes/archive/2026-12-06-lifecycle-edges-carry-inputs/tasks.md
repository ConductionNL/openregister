# Tasks: lifecycle-edges-carry-inputs

## 1. Build

- [x] 1.1 `inputs` added to `LifecycleEdgesValidator::EDGE_KEYS` and `LifecycleEdgesOptionsCheck::DEFAULTABLE_KEYS`; `defaults.inputs` that is not a list is reported `lifecycle-edges-malformed`.
- [x] 1.2 Unit tests: an edge's own inputs win over the default (`LifecycleEdgeListTest`), the engine publishes each edge's inputs in available actions (`TransitionEngineEdgesTest`), the check names `inputs` (`LifecycleEdgesOptionsCheckTest`). Lifecycle unit suite 733 OK.
- [x] 1.3 The edges table in `docs/features/workflow-automation.md` names `inputs`.

## 2. Verify

- [x] 2.1 Live on Nextcloud 34 + PostgreSQL 16: an edge with a default input accepts a transition that carries it and stores the value; the same transition with an undeclared field is refused.
  - Done 6 Dec 2026 (dossiq-1) on Nextcloud 34.0.6 + PostgreSQL 16 with OpenRegister main cbd0f440: an edges schema with `defaults.inputs` [note] publishes `note` on edge `go`; `POST /transition` `go` with `{note}` answers 200 and stores status b and the note; with `{secret}` 400 `does not accept input field(s): "secret"`; edge `close` with its own required `title` input publishes only `title` and refuses `note` with 400. No error-level log line from these requests.
