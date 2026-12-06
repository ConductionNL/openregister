# Tasks: lifecycle-edges-read-from-a-definition-object

Asked for by dossiq `gate-23-exceptions-retired` task 4.1 (dossiq retires `StatusTransitionService` when this lands).

## 1. Validation

- [ ] 1.1 `LifecycleAnnotationValidator`: accept `edges`; refuse `lifecycle-edges-missing-key`, `lifecycle-edges-malformed` and `lifecycle-edges-mode-conflict` (new `LifecycleEdgesValidator` beside `LifecycleGraphValidator`), and add `edges` to the rivals of `validateProviderModeConflicts()`.
- [ ] 1.2 PHPUnit for every refusal and for a well-formed block.

## 2. Resolution

- [ ] 2.1 `LifecycleEdgeResolver::transitionsFor(object, schema, block)`: find the one definition (`match`, `where`), decode `list`, map `keys`, return the static-map shape keyed by edge id or `edge-<n>`; memoise per request on (schema, match values, where values).
- [ ] 2.2 Fail closed: `lifecycle-edges-no-definition`, `lifecycle-edges-ambiguous-definition`; skip and log a malformed edge; an empty result counts as no definition.
- [ ] 2.3 PHPUnit: array and JSON-encoded lists, custom `keys`, missing id, no / two definitions, a broken edge beside a good one.

## 3. One shape downstream

- [ ] 3.1 Every reader of `annotation['transitions']` (`TransitionEngine` available actions and move, `LifecycleValidationListener`, `LifecycleActionListener`, the write boundary) asks for the object's transitions through one method that answers the static map or the resolved edges.
- [ ] 3.2 PHPUnit: an edge's authorization gate, guard and actions behave as a static transition's; a save outside the edges is refused.

## 4. Docs and proof

- [ ] 4.1 `docs/` lifecycle page: the `edges` block with dossiq's `workflowTemplate` as the example.
- [ ] 4.2 Live check on Nextcloud 34 + PostgreSQL 16: a schema with `edges` over a definition object offers only the listed moves, refuses a direct write outside them and runs an edge's action.
- [ ] 4.3 Tell dossiq (`gate-23-exceptions-retired` 4.1 ticks; its follow-up change declares `edges` on `case.status` and retires `StatusTransitionService`).
