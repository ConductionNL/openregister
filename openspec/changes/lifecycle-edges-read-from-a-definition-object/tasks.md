# Tasks: lifecycle-edges-read-from-a-definition-object

Asked for by dossiq `gate-23-exceptions-retired` task 4.1 (dossiq retires `StatusTransitionService` when this lands).

## 1. Validation

- [ ] 1.1 `LifecycleAnnotationValidator`: accept `edges`; refuse `lifecycle-edges-missing-key`, `lifecycle-edges-malformed` and `lifecycle-edges-mode-conflict` (new `LifecycleEdgesValidator` beside `LifecycleGraphValidator`), and add `edges` to the rivals of `validateProviderModeConflicts()`.
- [ ] 1.2 PHPUnit for every refusal and for a well-formed block.
  - Built 6 Dec 2026 (dossiq-1): `LifecycleEdgesValidator` with `LifecycleEdgesValidatorTest` (15 cases). NOT wired into `LifecycleAnnotationValidator` yet, on purpose: accepting `edges` before tasks 2-3 enforce it would let a schema declare moves nothing holds. 1.1 and 1.2 tick when it is wired with the resolver.

## 2. Resolution

- [ ] 2.1 `LifecycleEdgeResolver::transitionsFor(object, schema, block)`: find the one definition (`match`, `where`), decode `list`, map `keys`, return the static-map shape keyed by edge id or `edge-<n>`; memoise per request on (schema, match values, where values).
- [ ] 2.2 Fail closed: `lifecycle-edges-no-definition`, `lifecycle-edges-ambiguous-definition`; skip and log a malformed edge; an empty result counts as no definition.
- [ ] 2.3 PHPUnit: array and JSON-encoded lists, custom `keys`, missing id, no / two definitions, a broken edge beside a good one.
  - Pure half built 6 Dec 2026 (dossiq-1): `LifecycleEdgeList::read(definition, edges)` turns one definition's list (array or JSON-encoded) into the static-map shape keyed by edge id or `edge-<n>`, skips and reports malformed and duplicate-id edges; `LifecycleEdgeListTest` (6 cases). Lookup built too (dossiq-1, same day): `LifecycleEdgeResolver::transitionsFor(object, edges)` finds the one definition as the system (`match` off the object, `where` constants, empty value matches absent), memoises per request, logs skipped edges, refuses `lifecycle-edges-no-definition` / `lifecycle-edges-ambiguous-definition`; `LifecycleEdgeResolverTest` (5 cases). 2.1-2.3 tick when task 3 wires it (until then nothing reads it).

## 3. One shape downstream

- [ ] 3.1 Every reader of `annotation['transitions']` (`TransitionEngine` available actions and move, `LifecycleValidationListener`, `LifecycleActionListener`, the write boundary) asks for the object's transitions through one method that answers the static map or the resolved edges.
  - Save-path half built 6 Dec 2026 (dossiq-1): `LifecycleEditReader::declarationOf()` puts the object's resolved edges under `transitions` (so `LifecycleValidationListener`, `LifecycleActionListener`, `ApprovalChainGateListener` read them unchanged) and carries the resolver's refusal on `LifecycleDeclaration::$edgesRefusal`, which `LifecycleValidationListener` returns before the "no transitions, app-managed" early return. Left: `TransitionEngine` (available actions, the named move) and wiring the validator.
- [ ] 3.2 PHPUnit: an edge's authorization gate, guard and actions behave as a static transition's; a save outside the edges is refused.
  - Save-path cases in `tests/Unit/Listener/LifecycleEdgesModeTest.php`: a move along an edge passes, outside is `lifecycle-invalid-transition`, no / two definitions refuse, an edge's authorization refuses, an edge's actions run. Engine cases left.

## 4. Docs and proof

- [ ] 4.1 `docs/` lifecycle page: the `edges` block with dossiq's `workflowTemplate` as the example.
- [ ] 4.2 Live check on Nextcloud 34 + PostgreSQL 16: a schema with `edges` over a definition object offers only the listed moves, refuses a direct write outside them and runs an edge's action.
- [ ] 4.3 Tell dossiq (`gate-23-exceptions-retired` 4.1 ticks; its follow-up change declares `edges` on `case.status` and retires `StatusTransitionService`).
