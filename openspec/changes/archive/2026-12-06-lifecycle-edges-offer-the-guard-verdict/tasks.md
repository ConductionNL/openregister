# Tasks: lifecycle-edges-offer-the-guard-verdict

## 1. Build

- [x] 1.1 `LifecycleEdgeVerdicts::mark()` asks each listed edge's `requires` guard for the reader and marks a refused edge `blocked` with the guard's message; `TransitionEngine::availableActions()` uses it in the edges mode only, through `TransitionDispatch::$edgeVerdicts`.
- [x] 1.2 Unit tests (`LifecycleEdgeVerdictsTest`): refused edge blocked with the message, allowed and unguarded edges unchanged, a guard that cannot be resolved leaves the edge and logs, a refusal without a message keeps the description. Lifecycle, Listener and Flow unit suites 5843 OK; phpcs, phpstan, phpmd clean on the touched files.
- [x] 1.3 The edges section of `docs/features/workflow-automation.md` says what the available actions publish.

## 2. Verify

- [x] 2.1 Live on Nextcloud 34 + PostgreSQL 16 with dossiq's edges block.
  - Done 6 Dec 2026 (dossiq-1) on Nextcloud 34 + PostgreSQL 16.15, OpenRegister main 4537406e with this change, dossiq development 88d3c9fa with the demo seed: a case set as homed in another application lists its one edge with `blocked: true` and the description "This case is handled in Suite4Sociaal Domein, as SD-2026-4417." (before the change: listed open, `description: null`); taking the move through dossiq answers 409 `case-handled-elsewhere` and a plain PATCH of the status 422 `lifecycle-guard-denied`; another open case lists its edge without `blocked`.
