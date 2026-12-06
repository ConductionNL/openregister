# Tasks: lifecycle-edges-pin-and-defaults

## 1. Build

- [x] 1.1 `LifecycleEdgesValidator` accepts `pin` and `defaults` and refuses malformed ones; unit tests.
- [x] 1.2 `LifecycleEdgeList` fills absent `label`, `authorization`, `requires`, `actions` from `defaults`; an edge's own value wins; unit test.
- [x] 1.3 `LifecycleEdgeResolver` reads the pinned definition when the object carries a pin, refuses an unreadable pin, falls back to `match` only for an empty pin; unit tests.
- [x] 1.4 Docs: the edges table in `docs/features/workflow-automation.md` names `pin` and `defaults`.

## 2. Verify

- [x] 2.1 Lifecycle unit suite green; phpcs and phpstan clean on the changed files.
  - 6 Dec 2026 (dossiq-1): tests/Unit/Service/Lifecycle + LifecycleEdgesModeTest 704 OK; phpcs, phpstan and phpmd clean on the four files (the new checks live in `LifecycleEdgesOptionsCheck` to keep the validator under the class complexity limit). ComponentDependencyRulesTest red is pre-existing on main (34 cross-component edges, none in Lifecycle).
- [x] 2.2 Live on Nextcloud 34 + PostgreSQL 16: a pinned object moves along its pinned definition's edges while another definition is active; an unreadable pin refuses; a `defaults.requires` guard runs on an edge that names none.
  - 6 Dec 2026 (dossiq-1) on Nextcloud 34.0.6, PostgreSQL 16.15, OpenRegister main 122e0096: a definition schema with v3 (inactive: finaliseDenial a->b, go a->x) and v4 (active: new a->c), an item schema with `pin: workflowTemplate` and `defaults.requires` = DenialFinaliseGuard. available-actions: pinned item lists v3's two edges, unpinned item v4's edge, a pin naming a missing id lists none; every action carries the default `requires`. Moves: pinned finaliseDenial without regulatorReference 422 (the guard's message), with it 200 to b; pinned PUT to c (v4's edge) 422 "No transition allows"; bad pin PUT 422 "No lifecycle definition gives status its moves"; unpinned PUT to c 200. A `defaults.from` is reported as lifecycle-edges-malformed in the log (advisory, as every edges code; spec worded to that). nextcloud.log: 0 TypeError/ArgumentCountError/QueryException.

## 3. Archive

- [x] 3.1 Archive with the delta synced into `openspec/specs/object-lifecycle`.
