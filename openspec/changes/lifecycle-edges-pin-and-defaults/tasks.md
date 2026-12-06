# Tasks: lifecycle-edges-pin-and-defaults

## 1. Build

- [x] 1.1 `LifecycleEdgesValidator` accepts `pin` and `defaults` and refuses malformed ones; unit tests.
- [x] 1.2 `LifecycleEdgeList` fills absent `label`, `authorization`, `requires`, `actions` from `defaults`; an edge's own value wins; unit test.
- [x] 1.3 `LifecycleEdgeResolver` reads the pinned definition when the object carries a pin, refuses an unreadable pin, falls back to `match` only for an empty pin; unit tests.
- [x] 1.4 Docs: the edges table in `docs/features/workflow-automation.md` names `pin` and `defaults`.

## 2. Verify

- [x] 2.1 Lifecycle unit suite green; phpcs and phpstan clean on the changed files.
  - 6 Dec 2026 (dossiq-1): tests/Unit/Service/Lifecycle + LifecycleEdgesModeTest 704 OK; phpcs, phpstan and phpmd clean on the four files (the new checks live in `LifecycleEdgesOptionsCheck` to keep the validator under the class complexity limit). ComponentDependencyRulesTest red is pre-existing on main (34 cross-component edges, none in Lifecycle).
- [ ] 2.2 Live on Nextcloud 34 + PostgreSQL 16: a pinned object moves along its pinned definition's edges while another definition is active; an unreadable pin refuses; a `defaults.requires` guard runs on an edge that names none.

## 3. Archive

- [ ] 3.1 Archive with the delta synced into `openspec/specs/object-lifecycle`.
