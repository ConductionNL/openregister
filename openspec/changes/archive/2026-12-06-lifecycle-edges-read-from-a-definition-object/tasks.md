# Tasks: lifecycle-edges-read-from-a-definition-object

Asked for by dossiq `gate-23-exceptions-retired` task 4.1 (dossiq retires `StatusTransitionService` when this lands).

## 1. Validation

- [x] 1.1 `LifecycleAnnotationValidator`: accept `edges`; refuse `lifecycle-edges-missing-key`, `lifecycle-edges-malformed` and `lifecycle-edges-mode-conflict` (new `LifecycleEdgesValidator` beside `LifecycleGraphValidator`), and add `edges` to the rivals of `validateProviderModeConflicts()`.
- [x] 1.2 PHPUnit for every refusal and for a well-formed block.
  - Built 6 Dec 2026 (dossiq-1): `LifecycleEdgesValidator` with `LifecycleEdgesValidatorTest` (15 cases). NOT wired into `LifecycleAnnotationValidator` yet, on purpose: accepting `edges` before tasks 2-3 enforce it would let a schema declare moves nothing holds. Wired 6 Dec 2026 together with the engine: `LifecycleAnnotationValidator::validate()` checks an edges annotation first (field, endpoints, block, unscoped states).

## 2. Resolution

- [x] 2.1 `LifecycleEdgeResolver::transitionsFor(object, schema, block)`: find the one definition (`match`, `where`), decode `list`, map `keys`, return the static-map shape keyed by edge id or `edge-<n>`; memoise per request on (schema, match values, where values).
- [x] 2.2 Fail closed: `lifecycle-edges-no-definition`, `lifecycle-edges-ambiguous-definition`; skip and log a malformed edge; an empty result counts as no definition.
- [x] 2.3 PHPUnit: array and JSON-encoded lists, custom `keys`, missing id, no / two definitions, a broken edge beside a good one.
  - Pure half built 6 Dec 2026 (dossiq-1): `LifecycleEdgeList::read(definition, edges)` turns one definition's list (array or JSON-encoded) into the static-map shape keyed by edge id or `edge-<n>`, skips and reports malformed and duplicate-id edges; `LifecycleEdgeListTest` (6 cases). Lookup built too (dossiq-1, same day): `LifecycleEdgeResolver::transitionsFor(object, edges)` finds the one definition as the system (`match` off the object, `where` constants, empty value matches absent), memoises per request, logs skipped edges, refuses `lifecycle-edges-no-definition` / `lifecycle-edges-ambiguous-definition`; `LifecycleEdgeResolverTest` (5 cases). Read by the listeners and the engine since task 3.

## 3. One shape downstream

- [x] 3.1 Every reader of `annotation['transitions']` (`TransitionEngine` available actions and move, `LifecycleValidationListener`, `LifecycleActionListener`, the write boundary) asks for the object's transitions through one method that answers the static map or the resolved edges.
  - Save-path half built 6 Dec 2026 (dossiq-1): `LifecycleEditReader::declarationOf()` puts the object's resolved edges under `transitions` (so `LifecycleValidationListener`, `LifecycleActionListener`, `ApprovalChainGateListener` read them unchanged) and carries the resolver's refusal on `LifecycleDeclaration::$edgesRefusal`, which `LifecycleValidationListener` returns before the "no transitions, app-managed" early return. Engine half (same day): `TransitionEngine::lifecycleAnnotationFor()` puts the resolved edges under `transitions` for `availableActions()` and `transition()` (resolver via `TransitionDispatch`); no definition or no resolver leaves it empty (nothing offered, a named move is not declared). Left: `declaredInputs()` takes no object and still answers null for an edge.
- [x] 3.2 PHPUnit: an edge's authorization gate, guard and actions behave as a static transition's; a save outside the edges is refused.
  - Save-path cases in `tests/Unit/Listener/LifecycleEdgesModeTest.php`: a move along an edge passes, outside is `lifecycle-invalid-transition`, no / two definitions refuse, an edge's authorization refuses, an edge's actions run. Engine cases in `TransitionEngineEdgesTest` (only edges out of the current status offered, none without definition or resolver, an edge from elsewhere refused, a move without definition not declared, schema save accepts edges and refuses a second mode).

## 4. Docs and proof

- [x] 4.1 `docs/` lifecycle page: the `edges` block with dossiq's `workflowTemplate` as the example.
  - `docs/features/workflow-automation.md` "Edges mode (`edges`)", beside graph mode.
- [x] 4.2 Live check on Nextcloud 34 + PostgreSQL 16: a schema with `edges` over a definition object offers only the listed moves, refuses a direct write outside them and runs an edge's action.
  - Done 6 Dec 2026 (dossiq-1) on Nextcloud 34.0 + PostgreSQL 16.15, OpenRegister main 1d6a8236: schema save accepted a `dossier` schema with `edges` over a `route` definition; with one published route (start ontvangen->in-behandeling, weiger ontvangen->buiten-behandeling, sluit in-behandeling->afgehandeld) a PUT to `afgehandeld` answered 422 `lifecycle-invalid-transition`, POST transition `sluit` answered 422 "not allowed from current state", `start` moved the case to `in-behandeling`, available-actions then listed only `sluit`; a case of a type without a route listed no actions and its PUT answered `lifecycle-edges-no-definition`; with a second published route the PUT answered `lifecycle-edges-ambiguous-definition`; nextcloud.log had no TypeError, QueryException or unresolved service. Edge actions are covered by unit tests only (no registered action on the bare instance).
- [x] 4.3 Tell dossiq (`gate-23-exceptions-retired` 4.1 ticks; its follow-up change declares `edges` on `case.status` and retires `StatusTransitionService`).
  - dossiq#8509, #8511 and the archive PR tick dossiq `gate-23-exceptions-retired` 4.1.
