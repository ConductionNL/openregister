# Flow engine sync nodes, part 2

## Why

Building the Jira, Tempo and GitHub sync packages as flows (integriq #4995) hit five engine gaps (findings 22, 24, 26 and 28 of `integrations-as-flow-configuration`, work package 14). The packages worked around them by copying branches, mirroring state into settings, or not guarding at all:

- **22.** Branches that a route splits cannot be brought back together. Two edges into one node are an OR-merge, so the step after it runs once per branch, and an aggregate or anti-join there sees only one branch's items. `join: true` waits for every edge and deadlocks when the route does not take a branch. `github-case-publish` therefore carries its whole contract, create and write tail twice.
- **24.** A flow cannot read the state of something another app configures (a source's webhook registration), so that state was mirrored into settings, where it goes stale.
- **26.** No step gathers a whole stream into one item with a bound on its size.
- **28.** An anti-join whose right side is empty marks every left item as missing. When the right side is what a source still has, an empty read marks every case as removed.

## What changes

- A **join step** (`openregister.join`). Its input place is shared, so every branch that runs adds its items, and the engine fires it only when no token that can still reach it is left upstream (an inclusive join). A branch a route did not take is not waited for. With `key`, records of the same item that arrive over several branches are merged.
- A **collect step** (`openregister.collect`): every record into a list on one item, or one item per `groupBy` value, with an optional `cap` that fails the step or truncates (marked) when exceeded.
- An **entity-read step** (`openregister.entity-read`) and a contract other apps register readers on (`RegisterFlowEntityReadersEvent`): `entity` (like `integriq.source`) and `reference` name the entity, its state lands on `output`.
- **Anti-join `refuseEmptyRight`**: when true and no right item arrives, the step fails with a reason instead of emitting every left item.

## Impact

- Engine: `FlowEngine::selectTransition()` and `FlowStreamPass::finish()` skip a join step that still has a token upstream. Flows without a join step are unchanged.
- Builds on the WP1b branch (`feature/flow-engine-sync-nodes`, change `flow-engine-sync-readiness`), which adds the anti-join.
- integriq can register a reader for `integriq.source` (WP13 or a follow-up) and the packages can replace their duplicated branches with a join.
