# Tasks: lifecycle-edges-match-if-empty

## 1. Build

- [x] 1.1 `LifecycleEdgeResolver::wantedValues()` uses `matchIfEmpty[<definition property>]` when the object's value is empty; `LifecycleEdgesValidator` reports a `matchIfEmpty` that is not a map of scalars.
- [x] 1.2 Unit tests: empty value reads as the default and a set value as itself, without `matchIfEmpty` the old rule (`LifecycleEdgeResolverTest`); malformed `matchIfEmpty` reported, a well-formed one accepted (`LifecycleEdgesValidatorTest`). Lifecycle unit suite 736 OK.
- [x] 1.3 The edges table in `docs/features/workflow-automation.md` names `matchIfEmpty`.

## 2. Verify

- [x] 2.1 Live on Nextcloud 34 + PostgreSQL 16: an object with an empty match property moves along the edges of the definition `matchIfEmpty` names; without `matchIfEmpty` it is offered nothing.
  - Done 6 Dec 2026 (dossiq-1) on Nextcloud 34.0.6 + PostgreSQL 16 with OpenRegister main b71a21d7: with `matchIfEmpty: {name: flow}` an object without `route` is offered edge `go` and moves a -> b (200); the same block without `matchIfEmpty` offers nothing and refuses `go` with 422 (not declared); an object with `route: spoed` (no such definition) is offered nothing.
